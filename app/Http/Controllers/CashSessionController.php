<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashDrawer;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CashSessionCountRectification;
use App\Models\User;
use App\Services\CashClosureService;
use App\Services\CashExcelExportService;
use App\Services\CashMovementService;
use App\Services\CashReportService;
use App\Services\CashSessionService;
use App\Services\CashSessionCountRectificationService;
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
        $canViewAllSessions = $user->hasPermission('cajas.ver_todas');
        $openSession = CashSession::query()
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->orderByDesc('opened_at')
            ->first();
        $hasOpenSession = $openSession !== null;
        $openSessionStartedAt = $openSession?->opened_at?->copy()->timezone('America/La_Paz');
        $sessions = CashSession::query()
            ->with(['cashDrawer.branch', 'user', 'closedBy'])
            ->when(! $canViewAllSessions, fn ($query) => $query->where('status', 'open'))
            ->when(! $canViewAllSessions, fn ($query) => $query->where(function ($query) use ($user): void {
                $query->whereIn('cash_drawer_id', $user->assignedCashDrawers()->select('cash_drawers.id'))
                    ->orWhere('user_id', $user->id);
            }))
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(30);

        $drawers = $user->assignedCashDrawers()->with(['branch', 'currencies'])->get();
        $openDrawerIds = CashSession::query()->where('status', 'open')->pluck('cash_drawer_id')->all();
        $availableDrawers = $hasOpenSession
            ? $drawers->take(0)
            : $drawers->reject(fn (CashDrawer $drawer) => in_array($drawer->id, $openDrawerIds, true));
        $today = now('America/La_Paz')->toDateString();
        $openingContexts = $availableDrawers->mapWithKeys(function (CashDrawer $drawer) use ($today): array {
            $previous = CashSession::query()->where('cash_drawer_id', $drawer->id)->where('status', 'closed')
                ->whereDate('work_date', '<=', $today)
                ->with(['counts', 'cashDrawer.branch'])
                ->orderByDesc('work_date')->orderByDesc('closed_at')->orderByDesc('id')->first();
            $count = $previous?->counts->firstWhere('currency_code', 'BOB');
            $rectification = $count
                ? CashSessionCountRectification::query()->where('cash_session_count_id', $count->id)->orderByDesc('id')->first()
                : null;
            $sameDayReopen = $previous?->work_date?->toDateString() === $today;
            $effectiveCount = $rectification?->corrected_counted_amount ?? $count?->counted_amount;
            $observationsRequired = $previous && $effectiveCount === null;
            $differentDrawerPrevious = null;
            if (! $previous) {
                $differentDrawerPrevious = CashSession::query()
                    ->where('status', 'closed')
                    ->whereDate('work_date', '<', $today)
                    ->whereHas('cashDrawer', fn ($query) => $query->where('branch_id', $drawer->branch_id))
                    ->with('cashDrawer.branch')
                    ->orderByDesc('work_date')
                    ->orderByDesc('id')
                    ->first();
            }

            return [$drawer->id => [
                'suggested_amount' => $effectiveCount,
                'inherited_amount_cents' => $effectiveCount === null ? null : MoneyAmount::toCents($effectiveCount),
                'previous_session' => $previous,
                'previous_count' => $count,
                'rectification' => $rectification,
                'different_drawer_previous' => $differentDrawerPrevious,
                'same_day_reopen' => $sameDayReopen,
                'observations_required' => (bool) $observationsRequired,
            ]];
        });

        return view('cash-sessions.index', [
            'sessions' => $sessions,
            'canViewAllSessions' => $canViewAllSessions,
            'availableDrawers' => $availableDrawers,
            'hasOpenSession' => $hasOpenSession,
            'openSession' => $openSession,
            'openSessionStartedAt' => $openSessionStartedAt,
            'openingKeys' => $availableDrawers->mapWithKeys(fn (CashDrawer $drawer) => [$drawer->id => (string) Str::uuid()]),
            'openingContexts' => $openingContexts,
        ]);
    }

    public function open(Request $request, CashSessionService $service): RedirectResponse
    {
        $data = $request->validate([
            'cash_drawer_id' => ['required', 'integer', 'exists:cash_drawers,id'],
            'opening_idempotency_key' => ['required', 'uuid'],
            'opening_amount' => ['required', 'string', 'regex:/^\d{1,16}$/'],
            'opening_observations' => ['nullable', 'string', 'max:500'],
        ]);
        $drawer = CashDrawer::query()->findOrFail($data['cash_drawer_id']);
        Gate::authorize('openSession', $drawer);
        $session = $service->open(auth()->user(), $drawer->id, $data['opening_idempotency_key'], $data['opening_amount'], $data['opening_observations'] ?? null);

        return redirect()->route('cash-sessions.show', $session)->with('status', 'Jornada abierta.');
    }

    public function show(Request $request, CashSession $cashSession, CashReportService $reports): View
    {
        Gate::authorize('view', $cashSession);
        $filter = $request->validate(['payment_filter' => ['nullable', Rule::in(['pending', 'paid', 'all'])]])['payment_filter'] ?? 'pending';
        $currentBranchId = $cashSession->cashDrawer->branch_id;
        $report = $reports->forSession($cashSession, $filter);
        $report['receipt_edits'] = $reports->receiptEditsForSession($cashSession);

        return view('cash-sessions.show', [
            ...$report,
            'movementWorkers' => User::query()
                ->where('role', 'trabajador')
                ->where('is_active', true)
                ->whereHas('roleDefinition', fn ($query) => $query->where('is_active', true))
                ->orderBy('name')
                ->get(['id', 'name']),
            'movementBranches' => Branch::query()
                ->where('is_active', true)
                ->where('id', '<>', $currentBranchId)
                ->orderBy('name')
                ->get(['id', 'name']),
            'movementIdempotencyKey' => (string) Str::uuid(),
            'transferIdempotencyKey' => (string) Str::uuid(),
            'closingIdempotencyKey' => (string) Str::uuid(),
            'rectificationIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function status(CashSession $cashSession, CashReportService $reports)
    {
        Gate::authorize('view', $cashSession);
        $report = $reports->forSession($cashSession);

        return response()->json([
            'available' => MoneyAmount::localized($report['cash_real']),
            'available_cents' => (string) MoneyAmount::signedCents($report['cash_real']),
            'status' => $report['cash_status'],
            'purchase_value' => MoneyAmount::localized($report['receipt_totals']['purchase_value']),
            'paid_today' => MoneyAmount::localized($report['receipt_totals']['paid']),
            'paid_accumulated' => MoneyAmount::localized($report['pending_totals']['paid_accumulated']),
            'pending_amount' => MoneyAmount::localized($report['pending_totals']['amount']),
            'cash_to_get' => MoneyAmount::localized($report['cash_to_get']),
            'grams' => MoneyAmount::localizedDecimal($report['receipt_totals']['weight']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function showMovement(CashSession $cashSession, CashMovement $cashMovement): View
    {
        Gate::authorize('view', $cashSession);
        abort_unless((int) $cashMovement->cash_session_id === (int) $cashSession->id, 404);
        $cashMovement->load(['createdBy', 'counterpartyUser', 'receipt.identifier', 'receiptPayment.receipt.identifier']);
        $movementCode = $cashMovement->source_type === 'receipt' && $cashMovement->receipt
            ? ($cashMovement->receipt->identifier?->code ?? 'REC-'.$cashMovement->receipt->id)
            : ($cashMovement->source_type === 'internal_transfer'
                ? 'TRF-'.str_pad((string) $cashMovement->source_id, 8, '0', STR_PAD_LEFT)
                : 'MOV-'.str_pad((string) $cashMovement->id, 8, '0', STR_PAD_LEFT));

        return view('cash-sessions.movement', compact('cashSession', 'cashMovement', 'movementCode'));
    }

    public function storeMovement(Request $request, CashSession $cashSession, CashMovementService $service): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        $data = $request->validate([
            'movement_type' => ['required', Rule::in(['income', 'expense'])],
            'movement_reason' => ['required', 'string', Rule::in(['external_person', 'branch_receive', 'branch_send', 'expense'])],
            'amount' => ['required', 'string', 'regex:/^\\d{1,16}$/'],
            'currency_code' => ['sometimes', Rule::in(['BOB'])],
            'counterparty_selection' => ['required', 'string', 'max:16'],
            'other_person_name' => ['nullable', 'string', 'max:160'],
            'counterparty_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'concept' => ['required', 'string', 'max:255'],
            'observations' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $allowedReasons = $data['movement_type'] === 'income'
            ? ['external_person', 'branch_receive']
            : ['branch_send', 'external_person', 'expense'];
        if (! in_array($data['movement_reason'], $allowedReasons, true)) {
            throw ValidationException::withMessages(['movement_reason' => 'Elige un motivo correspondiente al tipo de movimiento.']);
        }

        $counterpartyUser = null;
        if ($data['counterparty_selection'] === 'other') {
            $other = $request->validate(['other_person_name' => ['required', 'string', 'min:2', 'max:160']]);
            $counterpartyName = trim($other['other_person_name']);
        } else {
            if (! ctype_digit($data['counterparty_selection']) || filled($data['other_person_name'] ?? null)) {
                throw ValidationException::withMessages(['counterparty_selection' => 'Elige a un trabajador o selecciona Otro para escribir el nombre.']);
            }
            $counterpartyUser = User::query()
                ->whereKey((int) $data['counterparty_selection'])
                ->where('role', 'trabajador')
                ->where('is_active', true)
                ->whereHas('roleDefinition', fn ($query) => $query->where('is_active', true))
                ->first();
            if (! $counterpartyUser) {
                throw ValidationException::withMessages(['counterparty_selection' => 'El trabajador seleccionado ya no está activo.']);
            }
            $counterpartyName = $counterpartyUser->name;
        }

        $isBranchMovement = in_array($data['movement_reason'], ['branch_receive', 'branch_send'], true);
        $counterpartyBranch = null;
        if ($isBranchMovement) {
            $branchData = $request->validate(['counterparty_branch_id' => ['required', 'integer', 'exists:branches,id']]);
            $counterpartyBranch = Branch::query()
                ->whereKey($branchData['counterparty_branch_id'])
                ->where('is_active', true)
                ->where('id', '<>', $cashSession->cashDrawer->branch_id)
                ->first();
            if (! $counterpartyBranch) {
                throw ValidationException::withMessages(['counterparty_branch_id' => 'Selecciona una sucursal activa distinta de la sucursal actual.']);
            }
        } elseif (filled($data['counterparty_branch_id'] ?? null)) {
            throw ValidationException::withMessages(['counterparty_branch_id' => 'La sucursal solo corresponde a un movimiento entre sucursales.']);
        }

        $isIncome = $data['movement_type'] === 'income';
        $service->record(
            session: $cashSession,
            user: $request->user(),
            direction: $data['movement_type'],
            amount: $data['amount'],
            currencyCode: 'BOB',
            concept: trim($data['concept']),
            reference: null,
            idempotencyKey: $data['idempotency_key'],
            sourceType: 'manual',
            observations: blank($data['observations'] ?? null) ? null : trim($data['observations']),
            receivedBranchName: $data['movement_reason'] === 'branch_receive' ? $counterpartyBranch?->name : null,
            sentBranchName: $data['movement_reason'] === 'branch_send' ? $counterpartyBranch?->name : null,
            incomeSource: $isIncome && $data['movement_reason'] === 'external_person' ? 'external' : null,
            externalIncomeName: $isIncome && $data['movement_reason'] === 'external_person' ? $counterpartyName : null,
            movementReason: $data['movement_reason'],
            counterpartyUserId: $counterpartyUser?->id,
            counterpartyName: $counterpartyName,
            counterpartyBranchId: $counterpartyBranch?->id,
        );

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Movimiento guardado; el saldo de esta caja se actualizó.');
    }

    public function storeTransferDeclaration(Request $request, CashSession $cashSession, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        abort_unless($cashSession->status === 'open', 404);
        $data = $request->validate([
            'direction' => ['required', Rule::in(['send', 'receive'])],
            'counterparty_branch_name' => ['required', 'string', 'min:2', 'max:160'],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}$/'],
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
        Gate::authorize('close', $cashSession);
        $rules = [
            'observations' => ['nullable', 'string', 'max:1000'],
            'closing_idempotency_key' => ['required', 'uuid'],
            'confirm_difference' => ['sometimes', 'accepted'],
            'handed_by_name' => ['required', 'string', 'max:160'],
            'handed_by_document' => ['required', 'string', 'max:40'],
            'received_by_name' => ['required', 'string', 'max:160'],
            'received_by_document' => ['required', 'string', 'max:40'],
        ];
        foreach ([10, 20, 50, 100, 200, 1, 2, 5] as $denomination) {
            $key = str_replace('.', '_', (string) $denomination);
            $rules['denominations.'.$key] = ['required', 'integer', 'min:0', 'max:1000000'];
        }
        foreach (['10', '20', '50', '100', '200'] as $key) {
            foreach (['fajos', 'paquetes'] as $bundleType) {
                $rules['bundles.'.$key.'.'.$bundleType] = ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'];
            }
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
            $data['handed_by_name'], $data['handed_by_document'], $data['received_by_name'], $data['received_by_document'], $data['bundles'] ?? null,
            $request->boolean('confirm_difference'),
        );

        return redirect()->route('cash-sessions.index')->with('status', 'Jornada cerrada. El conteo y cualquier diferencia quedaron registrados; el reporte queda disponible para Gerencia.');
    }

    public function rectifyCount(Request $request, CashSession $cashSession, CashSessionCountRectificationService $service): RedirectResponse
    {
        Gate::authorize('view', $cashSession);
        $data = $request->validate([
            'corrected_amount' => ['required', 'string', 'regex:/^\d{1,16}$/'],
            'reason' => ['required', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $rectification = $service->rectify($cashSession, auth()->user(), $data['corrected_amount'], $data['reason'], $data['idempotency_key']);

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Rectificación auditada. El conteo original se conserva y no se creó ningún movimiento de caja.')->with('rectification_id', $rectification->id);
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
        $data['receipt_edits'] = $reports->receiptEditsForSession($cashSession);

        $pdf = Pdf::loadView('cash-sessions.pdf', $data)
            // Oficio: 216 × 330 mm. Dompdf recibe las dimensiones en puntos.
            ->setPaper([0, 0, 612.283464567, 935.433070866], 'landscape');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $footerText = 'Página {PAGE_NUM} de {PAGE_COUNT}';
        $footerWidth = $dompdf->getFontMetrics()->getTextWidth('Página 88 de 88', $font, 12);
        $rightMargin = 8 * 72 / 25.4;
        $canvas->page_text(
            $canvas->get_width() - $rightMargin - $footerWidth,
            $canvas->get_height() - 8 * 72 / 25.4,
            $footerText,
            $font,
            12,
            [0.20, 0.28, 0.38],
        );

        return $pdf->download('reporte-diario-'.$cashSession->uuid.'.pdf');
    }

    public function excel(CashSession $cashSession, CashExcelExportService $exports)
    {
        Gate::authorize('view', $cashSession);

        return $exports->download($cashSession);
    }
}
