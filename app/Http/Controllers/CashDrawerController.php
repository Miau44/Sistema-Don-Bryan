<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashDrawerAssignment;
use App\Models\CashSession;
use App\Models\Currency;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashDrawerController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', CashDrawer::class);
        $query = CashDrawer::query()->with(['branch', 'currencies', 'assignments' => fn ($query) => $query->whereNull('ends_at')->with('user')])->orderBy('branch_id');
        if (! auth()->user()->hasPermission('cajas.ver_todas')) {
            $query->whereIn('cash_drawers.id', auth()->user()->assignedCashDrawers()->select('cash_drawers.id'));
        }

        return view('cash-drawers.index', ['drawers' => $query->get()]);
    }

    public function create(): View
    {
        Gate::authorize('manage', CashDrawer::class);

        return view('cash-drawers.form', ['drawer' => new CashDrawer, ...$this->formOptions()]);
    }

    public function show(CashDrawer $cashDrawer): View
    {
        Gate::authorize('view', $cashDrawer);
        $cashDrawer->load(['branch', 'currencies', 'assignments' => fn ($query) => $query->whereNull('ends_at')->with('user')]);

        return view('cash-drawers.show', ['drawer' => $cashDrawer]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', CashDrawer::class);
        $data = $this->validated($request);
        $drawer = DB::transaction(function () use ($data): CashDrawer {
            $drawer = CashDrawer::query()->create([
                'branch_id' => $data['branch_id'],
                'code' => strtoupper($data['code']),
                'name' => $data['name'],
            ]);
            $drawer->currencies()->sync($data['currencies']);
            $this->assign($drawer, $data['user_id'] ?? null);

            return $drawer;
        });
        $audit->record('caja_creada', $drawer, metadata: ['branch_id' => $drawer->branch_id, 'currencies' => $data['currencies']]);

        return redirect()->route('cash-drawers.index')->with('status', 'Caja creada.');
    }

    public function edit(CashDrawer $cashDrawer): View
    {
        Gate::authorize('manage', CashDrawer::class);
        $cashDrawer->load('currencies');
        $active = $cashDrawer->assignments()->whereNull('ends_at')->latest('starts_at')->first();

        return view('cash-drawers.form', ['drawer' => $cashDrawer, ...$this->formOptions(), 'selectedUser' => $active?->user_id]);
    }

    public function update(Request $request, CashDrawer $cashDrawer, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', CashDrawer::class);
        $data = $this->validated($request, $cashDrawer);
        DB::transaction(function () use ($data, $cashDrawer): void {
            $lockedDrawer = CashDrawer::query()->whereKey($cashDrawer->id)->lockForUpdate()->firstOrFail();
            if ((int) $data['branch_id'] !== (int) $lockedDrawer->branch_id && $lockedDrawer->sessions()->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'No se puede mover una caja con jornadas históricas; los reportes conservan su sucursal original.']);
            }
            $currenciesChanged = $lockedDrawer->currencies()->pluck('currencies.code')->sort()->values()->all()
                !== collect($data['currencies'])->sort()->values()->all();
            if ($currenciesChanged && $lockedDrawer->sessions()->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['currencies' => 'Cierra la jornada abierta antes de cambiar sus monedas habilitadas.']);
            }
            $lockedDrawer->update(['branch_id' => $data['branch_id'], 'code' => strtoupper($data['code']), 'name' => $data['name']]);
            $lockedDrawer->currencies()->sync($data['currencies']);
            $this->assign($lockedDrawer, $data['user_id'] ?? null);
        });
        $cashDrawer->refresh();
        $audit->record('caja_actualizada', $cashDrawer, metadata: ['currencies' => $data['currencies']]);

        return redirect()->route('cash-drawers.index')->with('status', 'Caja actualizada.');
    }

    public function toggle(Request $request, CashDrawer $cashDrawer, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', CashDrawer::class);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        DB::transaction(function () use ($cashDrawer): void {
            $lockedDrawer = CashDrawer::query()->whereKey($cashDrawer->id)->lockForUpdate()->firstOrFail();
            if ($lockedDrawer->is_active && $lockedDrawer->sessions()->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['cash_drawer' => 'Cierra la jornada abierta antes de desactivar esta caja.']);
            }
            $lockedDrawer->update(['is_active' => ! $lockedDrawer->is_active]);
            if (! $lockedDrawer->is_active) {
                $lockedDrawer->assignments()->whereNull('ends_at')->update(['ends_at' => now()]);
            }
        });
        $cashDrawer->refresh();
        $audit->record($cashDrawer->is_active ? 'caja_activada' : 'caja_desactivada', $cashDrawer, reason: $data['reason']);

        return back()->with('status', 'Estado de la caja actualizado.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?CashDrawer $drawer = null): array
    {
        return $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('cash_drawers', 'code')->where('branch_id', $request->input('branch_id'))->ignore($drawer?->id)],
            'name' => ['required', 'string', 'max:100'],
            'currencies' => ['required', 'array', 'size:1'],
            'currencies.*' => ['required', 'distinct', Rule::in(['BOB']), Rule::exists('currencies', 'code')->where('is_active', true)],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
    }

    private function assign(CashDrawer $drawer, ?int $userId): void
    {
        $drawer = CashDrawer::query()->whereKey($drawer->id)->lockForUpdate()->firstOrFail();
        $current = $drawer->assignments()->whereNull('ends_at')->latest('starts_at')->first();
        if ($current?->user_id === $userId) {
            return;
        }
        if (CashSession::query()->where('cash_drawer_id', $drawer->id)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['user_id' => 'Cierra la jornada abierta antes de cambiar su responsable.']);
        }
        $drawer->assignments()->whereNull('ends_at')->update(['ends_at' => now()]);
        if ($userId === null) {
            return;
        }
        $user = User::query()->where('is_active', true)->findOrFail($userId);
        abort_unless($user->requiresCashAssignment(), 422, 'El cargo del usuario no requiere asignación de caja.');
        CashDrawerAssignment::query()->create([
            'cash_drawer_id' => $drawer->id,
            'user_id' => $user->id,
            'starts_at' => now(),
            'assigned_by' => auth()->id(),
        ]);
    }

    /** @return array{branches: Collection, currencies: Collection, users: Collection} */
    private function formOptions(): array
    {
        return [
            'branches' => Branch::query()->where('is_active', true)->orderBy('code')->get(),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(),
            'users' => User::query()->where('is_active', true)->where('role', 'trabajador')->orderBy('name')->get(),
        ];
    }
}
