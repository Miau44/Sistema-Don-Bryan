<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Client;
use App\Models\CashReceiptItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MoneyAmount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('clientes.ver');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['activo', 'inactivo', 'todos'])],
        ]);

        $clients = Client::query()
            ->with(['registeredBy', 'registeredBranch'])
            ->when(($filters['status'] ?? 'activo') === 'activo', fn (Builder $query) => $query->where('is_active', true))
            ->when(($filters['status'] ?? '') === 'inactivo', fn (Builder $query) => $query->where('is_active', false))
            ->when(filled($filters['q'] ?? null), fn (Builder $query) => $this->applyTextSearch($query, $filters['q']))
            ->orderBy('paternal_surname')->orderBy('given_names')->paginate(25)->withQueryString();

        return view('clients.index', compact('clients', 'filters'));
    }

    public function create(): View
    {
        Gate::authorize('clientes.administrar');

        return view('clients.form', [
            'client' => new Client,
            'departments' => $this->departments(),
            'registrationBranches' => Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse|JsonResponse
    {
        $this->authorizeCreate($request);
        $this->normalizeIdentity($request);

        $existing = filled($request->input('ci')) ? Client::query()->where('ci', $request->input('ci'))->first() : null;
        if ($existing) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Ese CI ya está registrado. Selecciona el cliente existente para continuar.',
                    'existing_client' => $existing->is_active ? $this->clientPayload($existing, $request->user()->can('clientes.ver')) : null,
                ], 422);
            }
            throw ValidationException::withMessages(['ci' => 'Ese CI ya está registrado.']);
        }

        $data = $this->validated($request);
        if ($request->filled('cash_session_id')) {
            $registrationSession = CashSession::query()->with('cashDrawer')->findOrFail($request->integer('cash_session_id'));
            $registeredBranchId = (int) $registrationSession->cashDrawer->branch_id;
        } else {
            $registration = $request->validate([
                'registered_branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            ]);
            $registeredBranchId = $registration['registered_branch_id'] ?? null;
        }
        try {
            $client = DB::transaction(fn (): Client => Client::query()->create([
                ...$data,
                'is_active' => true,
                'registered_by' => $request->user()->id,
                'registered_branch_id' => $registeredBranchId,
            ]));
        } catch (\Illuminate\Database\QueryException $exception) {
            $existing = filled($data['ci'] ?? null) ? Client::query()->where('ci', $data['ci'])->first() : null;
            if (! $existing) {
                throw $exception;
            }
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Ese CI ya está registrado. Selecciona el cliente existente para continuar.',
                    'existing_client' => $existing->is_active ? $this->clientPayload($existing, $request->user()->can('clientes.ver')) : null,
                ], 422);
            }
            throw ValidationException::withMessages(['ci' => 'Ese CI ya está registrado.']);
        }
        $audit->record('cliente_creado', $client, metadata: [
            'client_id' => $client->id,
            'registered_by' => $request->user()->id,
            'registered_branch_id' => $registeredBranchId,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['client' => $this->clientPayload($client, $request->user()->can('clientes.ver'))], 201);
        }

        return redirect()->route('clients.show', $client)->with('status', 'Cliente registrado.');
    }

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'cash_session_id' => ['nullable', 'integer', 'exists:cash_sessions,id'],
        ]);
        if (isset($data['cash_session_id'])) {
            $session = CashSession::query()->findOrFail($data['cash_session_id']);
            Gate::authorize('operate', $session);
            abort_unless($session->status === 'open', 404);
        } else {
            Gate::authorize('clientes.ver');
        }

        $term = trim((string) ($data['q'] ?? ''));
        $clients = Client::query()->where('is_active', true)
            ->when($term !== '', fn (Builder $query) => $this->applyTextSearch($query, $term))
            ->orderBy('paternal_surname')->orderBy('given_names')->limit(15)->get();

        return response()->json([
            'results' => $clients->map(fn (Client $client): array => $this->clientPayload($client, $request->user()->can('clientes.ver')))->values(),
        ]);
    }

    public function show(Request $request, Client $client): View
    {
        Gate::authorize('clientes.ver');
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'material' => ['nullable', Rule::in(array_keys(self::materials()))],
        ]);
        $user = $request->user();
        $purchases = $this->visiblePurchases($client->receipts()->getQuery(), $user)
            ->with(['identifier', 'items', 'cashSession.cashDrawer.branch'])
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->whereDate('created_at', '<=', $to))
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $branchId) => $query->whereHas('cashSession.cashDrawer', fn (Builder $drawer) => $drawer->where('branch_id', $branchId)))
            ->when($filters['material'] ?? null, fn (Builder $query, string $material) => $query->whereHas('items', fn (Builder $items) => $items->where('material', $material)))
            ->latest('created_at')->latest('id')->paginate(20)->withQueryString();

        $statsPurchases = $this->visiblePurchases($client->receipts()->getQuery(), $user);
        $purchaseCount = (clone $statsPurchases)->count();
        $totalWeight = (string) ((clone $statsPurchases)->sum('weight_total') ?: '0');
        $lastPurchaseAt = (clone $statsPurchases)->max('created_at');
        $paidAmount = DB::table('cash_receipt_payments as payments')
            ->join('cash_receipts as receipts', 'receipts.id', '=', 'payments.cash_receipt_id')
            ->where('receipts.client_id', $client->id)
            ->where('receipts.operation_type', 'purchase')
            ->when(! $user->hasPermission('cajas.ver_todas'), fn ($query) => $query->whereIn('receipts.cash_session_id', $this->visiblePurchaseIds($client, $user)))
            ->sum('payments.amount');
        $weightedPurity = DB::table('cash_receipt_items as items')
            ->join('cash_receipts as receipts', 'receipts.id', '=', 'items.cash_receipt_id')
            ->where('receipts.client_id', $client->id)
            ->where('receipts.operation_type', 'purchase')
            ->when(! $user->hasPermission('cajas.ver_todas'), fn ($query) => $query->whereIn('receipts.cash_session_id', $this->visiblePurchaseIds($client, $user)))
            ->selectRaw('SUM(items.weight_grams * items.gold_purity) / NULLIF(SUM(items.weight_grams), 0) as weighted_purity')
            ->value('weighted_purity');
        $branchCount = (clone $statsPurchases)->join('cash_sessions', 'cash_sessions.id', '=', 'cash_receipts.cash_session_id')
            ->join('cash_drawers', 'cash_drawers.id', '=', 'cash_sessions.cash_drawer_id')->distinct()->count('cash_drawers.branch_id');
        $branches = $user->hasPermission('cajas.ver_todas')
            ? Branch::query()->where('is_active', true)->orderBy('name')->get()
            : $user->assignedBranches()->where('is_active', true)->orderBy('name')->get();

        return view('clients.show', [
            'client' => $client,
            'purchases' => $purchases,
            'filters' => $filters,
            'branches' => $branches,
            'stats' => [
                'purchase_count' => $purchaseCount,
                'weight_total' => MoneyAmount::localizedDecimal($totalWeight),
                'paid_total' => MoneyAmount::localized((string) $paidAmount),
                'weighted_purity' => $weightedPurity === null ? null : MoneyAmount::localizedDecimal((string) $weightedPurity),
                'last_purchase_at' => $lastPurchaseAt,
                'branch_count' => $branchCount,
            ],
        ]);
    }

    public function edit(Client $client): View
    {
        Gate::authorize('clientes.administrar');

        return view('clients.form', ['client' => $client, 'departments' => $this->departments()]);
    }

    public function update(Request $request, Client $client, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('clientes.administrar');
        $this->normalizeIdentity($request);
        $data = $this->validated($request, $client);
        $client->update($data);
        $audit->record('cliente_actualizado', $client, metadata: ['client_id' => $client->id]);

        return redirect()->route('clients.show', $client)->with('status', 'Datos del cliente actualizados; sus recibos históricos conservan la copia original.');
    }

    public function toggle(Request $request, Client $client, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('clientes.administrar');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $client->update(['is_active' => ! $client->is_active]);
        $audit->record($client->is_active ? 'cliente_activado' : 'cliente_desactivado', $client, reason: $data['reason']);

        return back()->with('status', $client->is_active ? 'Cliente reactivado.' : 'Cliente desactivado; su historial se conserva.');
    }

    /** @return array<string, string> */
    public static function materials(): array
    {
        return CashReceiptItem::MATERIALS;
    }

    /** @return array<string, string> */
    private function departments(): array
    {
        return ['Beni', 'Chuquisaca', 'Cochabamba', 'La Paz', 'Oruro', 'Pando', 'Potosí', 'Santa Cruz', 'Tarija'];
    }

    private function authorizeCreate(Request $request): void
    {
        if ($request->filled('cash_session_id')) {
            $session = CashSession::query()->findOrFail($request->integer('cash_session_id'));
            Gate::authorize('operate', $session);
            abort_unless($session->status === 'open', 404);

            return;
        }

        Gate::authorize('clientes.administrar');
    }

    private function normalizeIdentity(Request $request): void
    {
        $request->merge(['ci' => filled($request->input('ci')) ? mb_strtoupper(trim((string) $request->input('ci'))) : null]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Client $client = null): array
    {
        $data = $request->validate([
            'given_names' => ['required', 'string', 'max:150'],
            'paternal_surname' => ['required', 'string', 'max:100'],
            'maternal_surname' => ['required', 'string', 'max:100'],
            'ci' => ['nullable', 'string', 'max:60', Rule::unique('clients', 'ci')->ignore($client?->id)],
            'phone' => ['required', 'string', 'max:40'],
            'department' => ['required', Rule::in($this->departments())],
            'municipality' => ['required', 'string', 'max:120'],
            'association' => ['nullable', 'string', 'max:160'],
            'activity' => ['required', Rule::in(array_keys(Client::ACTIVITIES))],
            'merma_reference' => ['nullable', 'string', 'max:40'],
            'material_reference' => ['nullable', Rule::in(array_keys(self::materials()))],
            'observations' => ['nullable', 'string', 'max:4000'],
        ]);

        if (mb_strlen(trim(implode(' ', [$data['given_names'], $data['paternal_surname'], $data['maternal_surname']]))) > 160) {
            throw ValidationException::withMessages(['given_names' => 'El nombre completo no puede superar los 160 caracteres requeridos por los recibos.']);
        }

        return $data;
    }

    private function applyTextSearch(Builder $query, string $term): Builder
    {
        foreach (preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $query->where(function (Builder $match) use ($part): void {
                foreach (['given_names', 'paternal_surname', 'maternal_surname', 'ci', 'phone'] as $column) {
                    $match->orWhere($column, 'like', '%'.$part.'%');
                }
            });
        }

        return $query;
    }

    private function clientPayload(Client $client, bool $includePrivateDetails): array
    {
        $payload = [
            'id' => $client->id,
            'full_name' => $client->fullName(),
        ];

        if ($includePrivateDetails) {
            $payload += [
                'ci' => $client->ci,
                'phone' => $client->phone,
                'department' => $client->department,
                'municipality' => $client->municipality,
                'activity' => Client::ACTIVITIES[$client->activity] ?? $client->activity,
                'origin' => $client->municipality.', '.$client->department,
                'merma_reference' => $client->merma_reference,
                'material_reference' => $client->material_reference,
            ];
        }

        return $payload;
    }

    private function visiblePurchases(Builder $query, User $user): Builder
    {
        $query->where('operation_type', 'purchase');
        if (! $user->hasPermission('cajas.ver_todas')) {
            $query->whereHas('cashSession.cashDrawer', fn (Builder $drawer) => $drawer->whereIn('branch_id', $user->assignedCashDrawers()->select('branch_id')));
        }

        return $query;
    }

    private function visiblePurchaseIds(Client $client, User $user)
    {
        $query = $client->receipts()->select('cash_receipts.cash_session_id')->where('operation_type', 'purchase');
        if (! $user->hasPermission('cajas.ver_todas')) {
            $query->whereHas('cashSession.cashDrawer', fn (Builder $drawer) => $drawer->whereIn('branch_id', $user->assignedCashDrawers()->select('branch_id')));
        }

        return $query;
    }
}
