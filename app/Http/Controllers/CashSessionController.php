<?php

namespace App\Http\Controllers;

use App\Models\CashDrawer;
use App\Models\CashSession;
use App\Services\CashClosureService;
use App\Services\CashExcelExportService;
use App\Services\CashMovementService;
use App\Services\CashReportService;
use App\Services\CashSessionService;
use App\Services\CashTransferService;
use App\Services\MoneyAmount;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        $openingSuggestions = $availableDrawers->mapWithKeys(function (CashDrawer $drawer): array {
            $previous = CashSession::query()->where('cash_drawer_id', $drawer->id)->where('status', 'closed')
                ->whereDate('work_date', '<', now()->toDateString())->with('counts')->orderByDesc('work_date')->first();

            return [$drawer->id => $previous?->counts->firstWhere('currency_code', 'BOB')?->counted_amount ?? '0.00'];
        });

        return view('cash-sessions.index', [
            'sessions' => $sessions,
            'availableDrawers' => $availableDrawers,
            'openingKeys' => $availableDrawers->mapWithKeys(fn (CashDrawer $drawer) => [$drawer->id => (string) Str::uuid()]),
            'openingSuggestions' => $openingSuggestions,
        ]);
    }

    public function open(Request $request, CashSessionService $service): RedirectResponse
    {
        $data = $request->validate([
            'cash_drawer_id' => ['required', 'integer', 'exists:cash_drawers,id'],
            'opening_idempotency_key' => ['required', 'uuid'],
            'opening_amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'opening_observations' => ['nullable', 'string', 'max:500'],
        ]);
        $drawer = CashDrawer::query()->findOrFail($data['cash_drawer_id']);
        Gate::authorize('openSession', $drawer);
        $session = $service->open(auth()->user(), $drawer->id, $data['opening_idempotency_key'], $data['opening_amount'], $data['opening_observations'] ?? null);

        return redirect()->route('cash-sessions.show', $session)->with('status', 'Jornada abierta.');
    }

    public function show(CashSession $cashSession, CashReportService $reports): View
    {
        Gate::authorize('view', $cashSession);

        return view('cash-sessions.show', [
            ...$reports->forSession($cashSession),
            'movementIdempotencyKey' => (string) Str::uuid(),
            'transferIdempotencyKey' => (string) Str::uuid(),
            'closingIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function status(CashSession $cashSession, CashReportService $reports)
    {
        Gate::authorize('view', $cashSession);
        $report = $reports->forSession($cashSession);

        return response()->json([
            'available' => MoneyAmount::localized($report['cash_real']),
            'status' => $report['cash_status'],
            'purchase_value' => MoneyAmount::localized($report['receipt_totals']['purchase_value']),
            'paid_today' => MoneyAmount::localized($report['receipt_totals']['paid']),
            'paid_accumulated' => MoneyAmount::localized($report['pending_totals']['paid_accumulated']),
            'pending_amount' => MoneyAmount::localized($report['pending_totals']['amount']),
            'projected' => MoneyAmount::localized($report['cash_projected']),
            'grams' => MoneyAmount::localizedDecimal($report['receipt_totals']['weight']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function storeMovement(Request $request, CashSession $cashSession, CashMovementService $service): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        $receivedBranch = trim((string) $request->input('received_branch_name', '')) ?: null;
        $sentBranch = trim((string) $request->input('sent_branch_name', '')) ?: null;
        if ($request->input('income_source') === 'branch' || $receivedBranch !== null || $sentBranch !== null) {
            throw ValidationException::withMessages([
                'income_source' => 'Los movimientos entre sucursales deben declararse y confirmarse en Gerencia · Traslados.',
            ]);
        }
        if (! $request->filled('movement_type') && in_array($request->input('direction'), ['income', 'expense'], true)) {
            $request->merge(['movement_type' => $request->input('direction')]);
        }

        $data = $request->validate([
            'movement_type' => ['required', Rule::in(['income', 'expense'])],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'currency_code' => ['sometimes', Rule::in(['BOB'])],
            'income_source' => ['nullable', Rule::in(['other', 'external'])],
            'external_income_name' => ['nullable', 'string', 'max:160'],
            'concept' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'observations' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $externalIncomeName = trim((string) ($data['external_income_name'] ?? '')) ?: null;
        $incomeSource = $data['income_source'] ?? null;

        if ($data['movement_type'] === 'income') {
            $incomeSource ??= $externalIncomeName !== null ? 'external' : 'other';

            if ($incomeSource === 'external' && $externalIncomeName === null) {
                throw ValidationException::withMessages(['external_income_name' => 'Indica quién entregó el ingreso externo.']);
            }
            if ($incomeSource === 'other' && $externalIncomeName !== null) {
                throw ValidationException::withMessages(['income_source' => 'Elige si el ingreso viene de una sucursal o de una persona externa.']);
            }
        } elseif ($incomeSource !== null || $externalIncomeName !== null) {
            throw ValidationException::withMessages(['income_source' => 'El origen del ingreso solo corresponde a un ingreso.']);
        }

        $service->record(
            $cashSession,
            $request->user(),
            $data['movement_type'],
            $data['amount'],
            'BOB',
            $data['concept'],
            $data['reference'] ?? null,
            $data['idempotency_key'],
            observations: $data['observations'] ?? null,
            incomeSource: $incomeSource,
            externalIncomeName: $externalIncomeName,
        );

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Movimiento confirmado.');
    }

    public function storeTransferDeclaration(Request $request, CashSession $cashSession, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open', 404);
        $data = $request->validate([
            'direction' => ['required', Rule::in(['send', 'receive'])],
            'counterparty_branch_name' => ['required', 'string', 'min:2', 'max:160'],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'reference' => ['nullable', 'string', 'max:100'],
            'concept' => ['required', 'string', 'max:255'],
            'observations' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $transfers->declareFromTypedBranchName(
            $cashSession,
            $request->user(),
            $data['direction'],
            $data['counterparty_branch_name'],
            $data['amount'],
            $data['reference'] ?? null,
            $data['idempotency_key'],
            $data['concept'],
            $data['observations'] ?? null,
        );

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Declaración registrada. El efectivo solo cambia cuando coinciden ambas sucursales y gerencia confirma el traslado.');
    }

    public function close(Request $request, CashSession $cashSession, CashClosureService $service): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        $rules = [
            'observations' => ['nullable', 'string', 'max:1000'],
            'closing_idempotency_key' => ['required', 'uuid'],
            'handed_by_name' => ['required', 'string', 'max:160'],
            'handed_by_document' => ['required', 'string', 'max:40'],
            'received_by_name' => ['required', 'string', 'max:160'],
            'received_by_document' => ['required', 'string', 'max:40'],
        ];
        foreach ([10, 20, 50, 100, 200, 0.5, 1, 2, 5] as $denomination) {
            $key = str_replace('.', '_', (string) $denomination);
            $rules['denominations.'.$key] = ['required', 'integer', 'min:0', 'max:1000000'];
        }
        $data = $request->validate($rules);

        $service->close(
            $cashSession,
            auth()->user(),
            [],
            $data['observations'] ?? null,
            $data['closing_idempotency_key'],
            null,
            $data['denominations'],
            $data['handed_by_name'], $data['handed_by_document'], $data['received_by_name'], $data['received_by_document'],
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

        $pdf = Pdf::loadView('cash-sessions.pdf', $data)
            ->setPaper('a3', 'landscape');
        $pdf->render();

        return $pdf->download('reporte-diario-'.$cashSession->uuid.'.pdf');
    }

    public function excel(CashSession $cashSession, CashExcelExportService $exports)
    {
        Gate::authorize('view', $cashSession);

        return $exports->download($cashSession);
    }
}
