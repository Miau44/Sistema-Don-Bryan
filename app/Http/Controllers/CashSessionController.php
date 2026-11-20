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
            'closingIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function status(CashSession $cashSession, CashReportService $reports)
    {
        Gate::authorize('view', $cashSession);
        $report = $reports->forSession($cashSession);
        $bob = $report['balances']['BOB'] ?? ['theoretical' => '0.00'];

        return response()->json([
            'available' => MoneyAmount::localized($bob['theoretical']),
            'status' => $report['cash_status'],
            'purchases' => MoneyAmount::localized($report['receipt_totals']['paid']),
            'grams' => MoneyAmount::localizedDecimal($report['receipt_totals']['weight']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function storeMovement(Request $request, CashSession $cashSession, CashMovementService $service, CashTransferService $transfers): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        if (! $request->filled('movement_type') && in_array($request->input('direction'), ['income', 'expense'], true)) {
            $request->merge(['movement_type' => $request->input('direction')]);
        }
        $isTransfer = in_array($request->input('movement_type'), ['transfer_receive', 'transfer_send'], true);
        $data = $request->validate([
            'movement_type' => ['required', Rule::in(['income', 'expense', 'transfer_receive', 'transfer_send'])],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'currency_code' => ['sometimes', Rule::in(['BOB'])],
            'counterparty_branch_name' => [Rule::requiredIf($isTransfer), 'nullable', 'string', 'min:2', 'max:120'],
            'concept' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        if ($isTransfer) {
            $declaration = $transfers->declareFromTypedBranchName(
                $cashSession,
                $request->user(),
                $data['movement_type'] === 'transfer_send' ? 'send' : 'receive',
                $data['counterparty_branch_name'],
                $data['amount'],
                $data['reference'] ?? null,
                $data['idempotency_key'],
                $data['concept'],
            );

            $status = $declaration->status === 'matched'
                ? 'Las dos declaraciones coinciden y esperan confirmación de gerencia. La caja no cambió.'
                : 'Declaración de traslado pendiente; no cambió la caja.';

            return redirect()->route('cash-sessions.show', $cashSession)->with('status', $status);
        }

        $service->record(
            $cashSession,
            auth()->user(),
            $data['movement_type'],
            $data['amount'],
            'BOB',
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
