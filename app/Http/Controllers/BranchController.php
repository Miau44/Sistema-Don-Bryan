<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashSession;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Branch::class);
        $query = Branch::query()->orderBy('code');
        if (! auth()->user()->hasPermission('sucursales.ver_todas')) {
            $query->whereIn('id', auth()->user()->assignedBranches()->select('branches.id'));
            $query->withCount(['cashDrawers' => fn ($drawers) => $drawers->whereIn('cash_drawers.id', auth()->user()->assignedCashDrawers()->select('cash_drawers.id'))]);
        } else {
            $query->withCount('cashDrawers');
        }

        return view('branches.index', ['branches' => $query->get()]);
    }

    public function create(): View
    {
        Gate::authorize('manage', Branch::class);

        return view('branches.form', ['branch' => new Branch]);
    }

    public function show(Branch $branch): View
    {
        Gate::authorize('view', $branch);
        $drawers = $branch->cashDrawers();
        if (! auth()->user()->hasPermission('sucursales.ver_todas')) {
            $drawers->whereIn('cash_drawers.id', auth()->user()->assignedCashDrawers()->select('cash_drawers.id'));
        }
        $branch->setRelation('cashDrawers', $drawers->with('currencies')->with(['assignments' => fn ($query) => $query->whereNull('ends_at')->with('user')])->get());

        return view('branches.show', compact('branch'));
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', Branch::class);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', 'unique:branches,code'],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'cash_warning_threshold' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'cash_critical_threshold' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999.99'],
        ]);
        $data['cash_warning_threshold'] ??= '500.00';
        $data['cash_critical_threshold'] ??= '100.00';
        if ((float) $data['cash_warning_threshold'] <= (float) $data['cash_critical_threshold']) {
            throw ValidationException::withMessages(['cash_warning_threshold' => 'El umbral bajo debe ser mayor que el umbral crítico.']);
        }
        $branch = Branch::query()->create($data);
        $audit->record('sucursal_creada', $branch, metadata: ['code' => $branch->code]);

        return redirect()->route('branches.index')->with('status', 'Sucursal creada.');
    }

    public function edit(Branch $branch): View
    {
        Gate::authorize('manage', Branch::class);

        return view('branches.form', compact('branch'));
    }

    public function update(Request $request, Branch $branch, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', Branch::class);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', 'unique:branches,code,'.$branch->id],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'cash_warning_threshold' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'cash_critical_threshold' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999.99'],
        ]);
        $data['cash_warning_threshold'] ??= $branch->cash_warning_threshold;
        $data['cash_critical_threshold'] ??= $branch->cash_critical_threshold;
        if ((float) $data['cash_warning_threshold'] <= (float) $data['cash_critical_threshold']) {
            throw ValidationException::withMessages(['cash_warning_threshold' => 'El umbral bajo debe ser mayor que el umbral crítico.']);
        }
        $branch->update($data);
        $audit->record('sucursal_actualizada', $branch);

        return redirect()->route('branches.index')->with('status', 'Sucursal actualizada.');
    }

    public function toggle(Request $request, Branch $branch, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manage', Branch::class);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        DB::transaction(function () use ($branch): void {
            $lockedBranch = Branch::query()->whereKey($branch->id)->lockForUpdate()->firstOrFail();
            if ($lockedBranch->is_active && CashSession::query()
                ->where('status', 'open')
                ->whereIn('cash_drawer_id', $lockedBranch->cashDrawers()->select('cash_drawers.id'))
                ->exists()) {
                throw ValidationException::withMessages(['branch' => 'Cierra las jornadas abiertas de esta sucursal antes de desactivarla.']);
            }
            $lockedBranch->update(['is_active' => ! $lockedBranch->is_active]);
        });
        $branch->refresh();
        $audit->record($branch->is_active ? 'sucursal_activada' : 'sucursal_desactivada', $branch, reason: $data['reason']);

        return back()->with('status', 'Estado de la sucursal actualizado.');
    }
}
