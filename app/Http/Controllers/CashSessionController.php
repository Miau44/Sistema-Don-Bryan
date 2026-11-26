<?php

namespace App\Http\Controllers;

use App\Models\CashDrawer;
use App\Models\CashManagementFundingRequest;
use App\Models\CashSession;
use App\Services\CashClosureService;
use App\Services\CashExcelExportService;
use App\Services\CashMovementService;
use App\Services\CashManagementFundingService;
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
        $fundingRequests = CashManagementFundingRequest::query()
            ->where('cash_session_id', $cashSession->id)
            ->with(['requestedBy', 'authorizedBy', 'cashMovements'])
            ->orderByDesc('requested_at')
            ->get();

        return view('cash-sessions.show', [
            ...$reports->forSession($cashSession),
            'fundingRequests' => $fundingRequests,
            'receivableFundingRequests' => $fundingRequests->whereIn('status', ['authorized', 'partially_received']),
            'fundingRequestIdempotencyKey' => (string) Str::uuid(),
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
            'cash_to_get' => MoneyAmount::localized($report['cash_to_get']),
            'grams' => MoneyAmount::localizedDecimal($report['receipt_totals']['weight']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function storeMovement(Request $request, CashSession $cashSession, CashMovementService $service): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        if (! $request->filled('movement_type') && in_array($request->input('direction'), ['income', 'expense'], true)) {
            $request->merge(['movement_type' => $request->input('direction')]);
        }

        $movementTypes = ['income', 'expense', 'branch_receive', 'branch_send', 'owner_contribution'];
        $canRecordManagementContribution = config('cash.management_contributions_enabled');
        if ($canRecordManagementContribution) {
            $movementTypes[] = 'management_contribution';
        }

        $data = $request->validate([
            'movement_type' => ['required', Rule::in($movementTypes)],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'currency_code' => ['sometimes', Rule::in(['BOB'])],
            'income_source' => ['nullable', Rule::in(['other', 'external'])],
            'external_income_name' => ['nullable', 'string', 'max:160'],
            'counterparty_branch_name' => ['nullable', 'string', 'min:2', 'max:160'],
            'funding_request_id' => ['nullable', 'integer', Rule::exists('cash_management_funding_requests', 'id')],
            'concept' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'observations' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        if (in_array($data['movement_type'], ['branch_receive', 'branch_send'], true)) {
            $request->validate([
                'counterparty_branch_name' => ['required', 'string', 'min:2', 'max:160'],
            ]);
            app(CashTransferService::class)->declareFromTypedBranchName(
                $cashSession,
                $request->user(),
                $data['movement_type'] === 'branch_receive' ? 'receive' : 'send',
                trim($data['counterparty_branch_name']),
                $data['amount'],
                $data['reference'] ?? null,
                $data['idempotency_key'],
                $data['concept'],
                $data['observations'] ?? null,
            );

            return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Declaración guardada. El dinero solo cambiará de caja cuando coincidan las dos sucursales y Gerencia confirme.');
        }

        $externalIncomeName = trim((string) ($data['external_income_name'] ?? '')) ?: null;
        $movementType = $data['movement_type'];
        $direction = $movementType === 'expense' ? 'expense' : 'income';
        $incomeSource = null;

        if ($movementType === 'management_contribution') {
            if (! $canRecordManagementContribution) {
                abort(403);
            }
            if ($externalIncomeName === null) {
                throw ValidationException::withMessages(['external_income_name' => 'Indica quién entregó físicamente el dinero.']);
            }
            if (! isset($data['funding_request_id'])) {
                throw ValidationException::withMessages(['funding_request_id' => 'Selecciona una solicitud autorizada por Gerencia.']);
            }
            app(CashManagementFundingService::class)->receive(
                CashManagementFundingRequest::query()->findOrFail($data['funding_request_id']),
                $cashSession,
                $request->user(),
                $data['amount'],
                $externalIncomeName,
                $data['idempotency_key'],
            );

            return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Dinero de Gerencia recibido físicamente y registrado en caja.');
        }

        if ($movementType === 'income') {
            $incomeSource = $data['income_source'] ?? 'other';
            if ($incomeSource === 'external' && $externalIncomeName === null) {
                throw ValidationException::withMessages(['external_income_name' => 'Indica quién entregó el dinero.']);
            }
            if ($incomeSource === 'other' && $externalIncomeName !== null) {
                throw ValidationException::withMessages(['income_source' => 'Elige ingreso normal o aporte de una persona externa.']);
            }
        } elseif ($movementType === 'owner_contribution') {
            if ($externalIncomeName === null) {
                throw ValidationException::withMessages(['external_income_name' => 'Indica quién entregó físicamente el dinero.']);
            }
            if (isset($data['funding_request_id'])) {
                throw ValidationException::withMessages(['movement_type' => 'La solicitud autorizada solo corresponde a aportes de Gerencia.']);
            }
            $incomeSource = 'owner_funds';
            $data['concept'] = trim($data['concept']) ?: 'Aporte personal del propietario';
        } elseif ($externalIncomeName !== null || isset($data['income_source']) || isset($data['funding_request_id'])) {
            throw ValidationException::withMessages(['movement_type' => 'Los datos de origen solo se usan en ingresos de dinero.']);
        }

        $service->record(
            $cashSession,
            $request->user(),
            $direction,
            $data['amount'],
            'BOB',
            $data['concept'],
            $data['reference'] ?? null,
            $data['idempotency_key'],
            observations: $data['observations'] ?? null,
            incomeSource: $incomeSource,
            externalIncomeName: $externalIncomeName,
        );

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', $direction === 'income' ? 'Dinero recibido y registrado en caja.' : 'Gasto registrado.');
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
