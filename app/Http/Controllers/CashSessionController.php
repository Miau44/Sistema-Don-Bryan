<?php

namespace App\Http\Controllers;

use App\Models\CashDrawer;
use App\Models\CashSession;
use App\Services\CashClosureService;
use App\Services\CashExcelExportService;
use App\Services\CashMovementService;
use App\Services\CashReportService;
use App\Services\CashSessionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashSessionController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', CashSession::class);
        $user = auth()->user();
        $sessions = CashSession::query()
            ->with(['cashDrawer.branch', 'user', 'closedBy'])
            ->when(! $user->hasPermission('cajas.ver_todas'), fn ($query) => $query->whereIn('cash_drawer_id', $user->assignedCashDrawers()->select('cash_drawers.id')))
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(30);

        $drawers = $user->assignedCashDrawers()->with(['branch', 'currencies'])->get();
        $openDrawerIds = CashSession::query()->where('status', 'open')->pluck('cash_drawer_id')->all();
        $todaySessionDrawerIds = CashSession::query()->whereDate('work_date', now()->toDateString())->pluck('cash_drawer_id')->all();
        $availableDrawers = $drawers->reject(fn (CashDrawer $drawer) => in_array($drawer->id, $openDrawerIds, true) || in_array($drawer->id, $todaySessionDrawerIds, true));

        return view('cash-sessions.index', [
            'sessions' => $sessions,
            'availableDrawers' => $availableDrawers,
            'openingKeys' => $availableDrawers->mapWithKeys(fn (CashDrawer $drawer) => [$drawer->id => (string) Str::uuid()]),
        ]);
    }

    public function open(Request $request, CashSessionService $service): RedirectResponse
    {
        $data = $request->validate([
            'cash_drawer_id' => ['required', 'integer', 'exists:cash_drawers,id'],
            'opening_idempotency_key' => ['required', 'uuid'],
        ]);
        $drawer = CashDrawer::query()->findOrFail($data['cash_drawer_id']);
        Gate::authorize('openSession', $drawer);
        $session = $service->open(auth()->user(), $drawer->id, $data['opening_idempotency_key']);

        return redirect()->route('cash-sessions.show', $session)->with('status', 'Jornada abierta.');
    }

    public function show(CashSession $cashSession, CashReportService $reports): View
    {
        Gate::authorize('view', $cashSession);

        return view('cash-sessions.show', [
            ...$reports->forSession($cashSession),
            'movementIdempotencyKey' => (string) Str::uuid(),
            'closingIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function storeMovement(Request $request, CashSession $cashSession, CashMovementService $service): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        $data = $request->validate([
            'direction' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'currency_code' => ['required', Rule::in($cashSession->balances()->pluck('currency_code')->all())],
            'concept' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $service->record(
            $cashSession,
            auth()->user(),
            $data['direction'],
            $data['amount'],
            $data['currency_code'],
            $data['concept'],
            $data['reference'] ?? null,
            $data['idempotency_key'],
        );

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Movimiento confirmado.');
    }

    public function close(Request $request, CashSession $cashSession, CashClosureService $service): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        $rules = [
            'observations' => ['nullable', 'string', 'max:1000'],
            'closing_idempotency_key' => ['required', 'uuid'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
        foreach ($cashSession->balances()->pluck('currency_code') as $currencyCode) {
            $rules['counted_amounts.'.$currencyCode] = ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'];
        }
        $data = $request->validate($rules);

        $service->close(
            $cashSession,
            auth()->user(),
            $data['counted_amounts'],
            $data['observations'] ?? null,
            $data['closing_idempotency_key'],
            $request->file('photo'),
        );

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Jornada cerrada. El conteo y cualquier diferencia quedaron registrados.');
    }

    public function photo(CashSession $cashSession)
    {
        Gate::authorize('view', $cashSession);
        abort_unless($cashSession->photo_path && Storage::disk('local')->exists($cashSession->photo_path), 404);

        return Storage::disk('local')->download($cashSession->photo_path, 'arqueo-'.$cashSession->uuid);
    }

    public function pdf(CashSession $cashSession, CashReportService $reports)
    {
        Gate::authorize('view', $cashSession);
        $data = $reports->forSession($cashSession);

        return Pdf::loadView('cash-sessions.pdf', $data)
            ->setPaper('a4', 'landscape')
            ->download('reporte-diario-'.$cashSession->uuid.'.pdf');
    }

    public function excel(CashSession $cashSession, CashExcelExportService $exports)
    {
        Gate::authorize('view', $cashSession);

        return $exports->download($cashSession);
    }
}
