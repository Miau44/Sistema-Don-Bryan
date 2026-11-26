<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashManagementFundingRequest;
use App\Models\CashSession;
use App\Services\CashManagementFundingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashManagementFundingRequestController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('cajas.administrar');
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'status' => ['nullable', Rule::in(['pending', 'authorized', 'partially_received', 'received', 'rejected'])],
        ]);
        $requests = CashManagementFundingRequest::query()
            ->with([
                'cashSession.cashDrawer.branch',
                'requestedBy',
                'authorizedBy',
                'cashMovements',
            ])
            ->when($filters['branch_id'] ?? null, fn ($query, int $branchId) => $query->whereHas(
                'cashSession.cashDrawer',
                fn ($drawer) => $drawer->where('branch_id', $branchId),
            ))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'authorized' THEN 1 WHEN 'partially_received' THEN 2 ELSE 3 END")
            ->orderByDesc('requested_at')
            ->paginate(30)
            ->withQueryString();

        return view('cash-management-funding-requests.index', [
            'requests' => $requests,
            'branches' => Branch::query()->where('is_active', true)->orderBy('code')->get(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request, CashSession $cashSession, CashManagementFundingService $service): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        $data = $request->validate([
            'amount_requested' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $fundingRequest = $service->request($cashSession, $request->user(), $data['amount_requested'], $data['reason'], $data['idempotency_key']);

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', $fundingRequest->request_code.' enviada a Gerencia. La solicitud no cambia el dinero disponible en caja.');
    }

    public function receive(Request $request, CashSession $cashSession, CashManagementFundingService $service): RedirectResponse
    {
        Gate::authorize('operate', $cashSession);
        $data = $request->validate([
            'funding_request_id' => ['required', 'integer', Rule::exists('cash_management_funding_requests', 'id')],
            'amount' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/'],
            'external_income_name' => ['required', 'string', 'min:2', 'max:160'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $requestRecord = CashManagementFundingRequest::query()->findOrFail($data['funding_request_id']);
        $service->receive($requestRecord, $cashSession, $request->user(), $data['amount'], $data['external_income_name'], $data['idempotency_key']);

        return redirect()->route('cash-sessions.show', $cashSession)->with('status', 'Dinero de Gerencia recibido físicamente y registrado en caja.');
    }

    public function authorizeRequest(CashManagementFundingRequest $fundingRequest, Request $request, CashManagementFundingService $service): RedirectResponse
    {
        Gate::authorize('cajas.administrar');
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:255']]);
        $service->decide($fundingRequest, $request->user(), true, $data['decision_note'] ?? null);

        return redirect()->route('cash-management-funding-requests.index')->with('status', $fundingRequest->request_code.' autorizada. El dinero aún no cuenta como recibido.');
    }

    public function rejectRequest(CashManagementFundingRequest $fundingRequest, Request $request, CashManagementFundingService $service): RedirectResponse
    {
        Gate::authorize('cajas.administrar');
        $data = $request->validate(['decision_note' => ['required', 'string', 'min:3', 'max:255']]);
        $service->decide($fundingRequest, $request->user(), false, $data['decision_note']);

        return redirect()->route('cash-management-funding-requests.index')->with('status', $fundingRequest->request_code.' marcada como no autorizada.');
    }
}
