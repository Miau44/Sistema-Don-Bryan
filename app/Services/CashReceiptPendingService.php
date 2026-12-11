<?php

namespace App\Services;

use App\Models\CashReceipt;
use App\Models\CashSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class CashReceiptPendingService
{
    /** @return array{receipts: \Illuminate\Contracts\Pagination\LengthAwarePaginator, pending_count: int, pending_amount: string, filters: array<string, mixed>} */
    public function forManagement(array $filters): array
    {
        $query = $this->purchaseQuery()
            ->with(['identifier', 'cashSession.cashDrawer.branch'])
            ->withMax('payments as last_paid_at', 'paid_at')
            ->when($filters['branch_id'] ?? null, fn (Builder $builder, int $branchId) => $builder->whereHas(
                'cashSession.cashDrawer',
                fn (Builder $drawer) => $drawer->where('branch_id', $branchId),
            ))
            ->when($filters['from'] ?? null, fn (Builder $builder, string $date) => $builder->whereHas(
                'cashSession',
                fn (Builder $session) => $session->whereDate('work_date', '>=', $date),
            ))
            ->when($filters['to'] ?? null, fn (Builder $builder, string $date) => $builder->whereHas(
                'cashSession',
                fn (Builder $session) => $session->whereDate('work_date', '<=', $date),
            ))
            ->when($filters['customer'] ?? null, fn (Builder $builder, string $customer) => $builder->where('cash_receipts.customer_name', 'like', '%'.$customer.'%'))
            ->when($filters['code'] ?? null, fn (Builder $builder, string $code) => $builder->whereHas(
                'identifier',
                fn (Builder $identifier) => $identifier->where('code', 'like', '%'.$code.'%'),
            ))
            ->orderByDesc('cash_receipts.created_at')
            ->orderByDesc('cash_receipts.id');

        $pendingCount = 0;
        $pendingCents = 0;
        foreach ((clone $query)->get(['cash_receipts.id', 'cash_receipts.subtotal', 'cash_receipts.cancelled_total']) as $receipt) {
            $paidCents = MoneyAmount::toCents((string) ($receipt->paid_total ?? '0.00'));
            $remainingCents = MoneyAmount::toCents($receipt->subtotal ?? $receipt->cancelled_total) - $paidCents;
            if ($remainingCents > 0) {
                $pendingCount++;
                $pendingCents += $remainingCents;
            }
        }

        $status = $filters['status'] ?? 'pending';
        if ($status !== 'all') {
            $query->whereRaw('COALESCE(cash_receipts.subtotal, cash_receipts.cancelled_total) '.($status === 'paid' ? '<=' : '>').' COALESCE((SELECT SUM(cash_receipt_payments.amount) FROM cash_receipt_payments WHERE cash_receipt_payments.cash_receipt_id = cash_receipts.id), 0)');
        }

        return [
            'receipts' => (clone $query)->paginate(25)->withQueryString(),
            'pending_count' => $pendingCount,
            'pending_amount' => MoneyAmount::fromCents($pendingCents),
            'filters' => $filters,
        ];
    }

    /** @return array{count: int, amount: string} */
    public function currentForDrawer(int $cashDrawerId): array
    {
        return $this->summarize($this->pendingQuery()
            ->whereHas('cashSession', fn (Builder $session) => $session->where('cash_drawer_id', $cashDrawerId))
            ->get(['cash_receipts.id', 'cash_receipts.subtotal', 'cash_receipts.cancelled_total']));
    }

    /** @return array{count: int, amount: string} */
    public function currentForBranch(int $branchId): array
    {
        return $this->summarize($this->pendingQuery()
            ->whereHas('cashSession.cashDrawer', fn (Builder $drawer) => $drawer->where('branch_id', $branchId))
            ->get(['cash_receipts.id', 'cash_receipts.subtotal', 'cash_receipts.cancelled_total']));
    }

    /**
     * @return array{receipts: \Illuminate\Support\Collection<int, CashReceipt>, pending_receipts: \Illuminate\Support\Collection<int, CashReceipt>, count: int, amount: string, paid_amount: string}
     */
    public function snapshotForBranch(CashSession $session, Carbon $cutoff, bool $includePreviousDays = false): array
    {
        $receipts = CashReceipt::query()
            ->where('operation_type', 'purchase')
            ->where('currency_code', 'BOB')
            ->where('cash_receipts.created_at', '<=', $cutoff)
            ->whereHas('cashSession.cashDrawer', fn (Builder $query) => $query->where('branch_id', $session->cashDrawer->branch_id))
            ->when(! $includePreviousDays, fn (Builder $query) => $query->whereHas(
                'cashSession',
                fn (Builder $cashSessionQuery) => $cashSessionQuery->whereDate('work_date', $session->work_date),
            ))
            ->with([
                'identifier',
                'cashSession.cashDrawer.branch',
                'payments' => fn ($query) => $query->where('paid_at', '<=', $cutoff),
            ])
            ->orderBy('cash_receipts.created_at')
            ->orderBy('cash_receipts.id')
            ->get();

        $pendingReceipts = $receipts->filter(fn (CashReceipt $receipt): bool => MoneyAmount::toCents($receipt->remaining_amount) > 0)->values();
        $pendingCents = $pendingReceipts->sum(fn (CashReceipt $receipt): int => MoneyAmount::toCents($receipt->remaining_amount));
        $paidCents = $receipts->sum(fn (CashReceipt $receipt): int => MoneyAmount::toCents($receipt->paid_amount));

        return [
            'receipts' => $receipts,
            'pending_receipts' => $pendingReceipts,
            'count' => $pendingReceipts->count(),
            'amount' => MoneyAmount::fromCents($pendingCents),
            'paid_amount' => MoneyAmount::fromCents($paidCents),
        ];
    }

    /** @param iterable<CashReceipt> $receipts
     *  @return array{count: int, amount: string}
     */
    private function summarize(iterable $receipts): array
    {
        $count = 0;
        $pendingCents = 0;
        foreach ($receipts as $receipt) {
            $paidCents = MoneyAmount::toCents((string) ($receipt->paid_total ?? '0.00'));
            $remainingCents = MoneyAmount::toCents($receipt->subtotal ?? $receipt->cancelled_total) - $paidCents;
            if ($remainingCents > 0) {
                $count++;
                $pendingCents += $remainingCents;
            }
        }

        return ['count' => $count, 'amount' => MoneyAmount::fromCents($pendingCents)];
    }

    private function pendingQuery(): Builder
    {
        return $this->purchaseQuery()
            ->whereRaw('COALESCE(cash_receipts.subtotal, cash_receipts.cancelled_total) > COALESCE((SELECT SUM(cash_receipt_payments.amount) FROM cash_receipt_payments WHERE cash_receipt_payments.cash_receipt_id = cash_receipts.id), 0)');
    }

    private function purchaseQuery(): Builder
    {
        return CashReceipt::query()
            ->where('cash_receipts.operation_type', 'purchase')
            ->where('cash_receipts.currency_code', 'BOB')
            ->withSum('payments as paid_total', 'amount');
    }
}
