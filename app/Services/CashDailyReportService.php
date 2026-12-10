<?php

namespace App\Services;

use App\Models\CashReceipt;
use App\Models\CashReceiptPayment;
use App\Models\CashSession;
class CashDailyReportService
{
    public function __construct(private readonly CashReportService $reports) {}

    /** @return array<string, mixed> */
    public function forToday(): array
    {
        $sessions = CashSession::query()
            ->whereDate('work_date', today())
            ->with(['cashDrawer.branch', 'user'])
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get();

        $dailyReports = [];
        $purchaseCount = 0;
        $weightTotal = '0.000000';
        $barSubtotalCents = 0;
        $adjustmentCents = 0;
        $purchaseValueCents = 0;
        $dailyPendingCents = 0;
        $cashExpectedCents = 0;
        $cashCountedCents = 0;
        $cashDifferenceCents = 0;
        $movementRows = [];
        $denominationRows = [];

        $denominationUnitCents = ['10' => 1000, '20' => 2000, '50' => 5000, '100' => 10000, '200' => 20000, '1' => 100, '2' => 200, '5' => 500];

        foreach ($sessions as $session) {
            $report = $this->reports->forSession($session, 'all');
            $dailyReports[] = ['session' => $report['session'], 'report' => $report];
            $purchaseCount += $report['bob_receipts']->count();
            $weightTotal = MoneyAmount::addDecimals($weightTotal, $report['receipt_totals']['weight']);
            $barSubtotalCents += MoneyAmount::toCents($report['receipt_totals']['bar_subtotal']);
            $adjustmentCents += MoneyAmount::toCents($report['receipt_totals']['adjustments']);
            $purchaseValueCents += MoneyAmount::toCents($report['receipt_totals']['purchase_value']);
            $cashExpectedCents += MoneyAmount::signedCents($report['cash_theoretical']);
            if ($report['cash_counted'] !== null) {
                $cashCountedCents += MoneyAmount::toCents($report['cash_counted']);
            }
            if ($report['cash_close_difference'] !== null) {
                $cashDifferenceCents += MoneyAmount::signedCents($report['cash_close_difference']);
            }

            foreach ($report['movement_history'] as $entry) {
                $movementRows[] = ['session' => $report['session'], 'entry' => $entry];
            }

            $count = $report['session']->counts->firstWhere('currency_code', 'BOB');
            if ($count && is_array($count->denomination_counts)) {
                $bundles = $count->denomination_bundles ?? [];
                foreach ($denominationUnitCents as $key => $unitCents) {
                    $quantity = (int) ($count->denomination_counts[$key] ?? 0);
                    $bundle = $bundles[$key] ?? [];
                    $isBill = in_array((string) $key, ['10', '20', '50', '100', '200'], true);
                    $denominationRows[] = [
                        'session' => $report['session'],
                        'label' => in_array((string) $key, ['10', '20', '50', '100', '200'], true) ? 'Billete Bs '.$key : 'Moneda Bs '.$key,
                        'loose' => (int) ($bundle['manual'] ?? $quantity),
                        'bundles' => $isBill ? (int) ($bundle['fajos'] ?? 0) : null,
                        'packages' => $isBill ? (int) ($bundle['paquetes'] ?? 0) : null,
                        'pieces' => $quantity,
                        'amount' => MoneyAmount::fromCents($unitCents * $quantity),
                    ];
                }
            }
        }

        $dailyReceiptIds = collect($dailyReports)
            ->flatMap(fn (array $daily) => $daily['report']['bob_receipts']->pluck('id'))
            ->unique()
            ->values();
        $paymentsByReceipt = $dailyReceiptIds->isEmpty()
            ? collect()
            : CashReceiptPayment::query()
                ->whereIn('cash_receipt_id', $dailyReceiptIds)
                ->where('paid_at', '<=', now())
                ->orderBy('paid_at')
                ->orderBy('id')
                ->get()
                ->groupBy('cash_receipt_id');

        foreach ($dailyReports as &$daily) {
            $report = $daily['report'];
            $paidCumulativeCents = 0;
            $sessionPendingCents = 0;
            $sessionPendingCount = 0;
            foreach ($report['bob_receipts'] as $receipt) {
                $payments = $paymentsByReceipt->get($receipt->id, collect());
                $receipt->setRelation('payments', $payments);
                $paidCents = $payments->sum(fn (CashReceiptPayment $payment): int => MoneyAmount::toCents($payment->amount));
                $pendingCents = max(0, MoneyAmount::toCents($receipt->subtotal ?? $receipt->cancelled_total) - $paidCents);
                $paidCumulativeCents += $paidCents;
                $sessionPendingCents += $pendingCents;
                $sessionPendingCount += $pendingCents > 0 ? 1 : 0;
                $report['receipt_running'][$receipt->id]['paid'] = MoneyAmount::fromCents($paidCents);
                $report['receipt_running'][$receipt->id]['paid_cumulative'] = MoneyAmount::fromCents($paidCumulativeCents);
                $report['receipt_running'][$receipt->id]['pending'] = MoneyAmount::fromCents($pendingCents);
                $report['receipt_running'][$receipt->id]['payment_status'] = $pendingCents === 0 ? 'Pagado' : 'Pendiente';
                $report['receipt_running'][$receipt->id]['last_paid_at'] = $payments->last()?->paid_at;
            }
            $report['receipt_totals']['pending'] = MoneyAmount::fromCents($sessionPendingCents);
            $report['receipt_totals']['pending_count'] = $sessionPendingCount;
            $dailyPendingCents += $sessionPendingCents;
            $daily['report'] = $report;
        }
        unset($daily);

        usort($movementRows, static function (array $left, array $right): int {
            $timeComparison = $left['entry']['occurred_at']->getTimestamp() <=> $right['entry']['occurred_at']->getTimestamp();

            return $timeComparison !== 0 ? $timeComparison : $left['session']->id <=> $right['session']->id;
        });

        $pendingReceipts = CashReceipt::query()
            ->where('cash_receipts.operation_type', 'purchase')
            ->where('cash_receipts.currency_code', 'BOB')
            ->whereRaw('COALESCE(cash_receipts.subtotal, cash_receipts.cancelled_total) > COALESCE((SELECT SUM(cash_receipt_payments.amount) FROM cash_receipt_payments WHERE cash_receipt_payments.cash_receipt_id = cash_receipts.id), 0)')
            ->with([
                'identifier',
                'cashSession.user',
                'cashSession.cashDrawer.branch',
                'payments',
            ])
            ->orderByDesc('cash_receipts.created_at')
            ->orderByDesc('cash_receipts.id')
            ->get();
        $allPendingCents = $pendingReceipts->sum(fn (CashReceipt $receipt): int => MoneyAmount::toCents($receipt->remaining_amount));

        return [
            'work_date' => today(),
            'daily_reports' => $dailyReports,
            'purchase_count' => $purchaseCount,
            'weight' => $weightTotal,
            'bar_subtotal' => MoneyAmount::fromCents($barSubtotalCents),
            'adjustments' => MoneyAmount::fromCents($adjustmentCents),
            'purchase_value' => MoneyAmount::fromCents($purchaseValueCents),
            'daily_pending' => MoneyAmount::fromCents($dailyPendingCents),
            'pending_receipts' => $pendingReceipts,
            'pending_count' => $pendingReceipts->count(),
            'pending_amount' => MoneyAmount::fromCents($allPendingCents),
            'movement_rows' => $movementRows,
            'cash_count_rows' => $dailyReports,
            'denomination_rows' => $denominationRows,
            'cash_expected' => MoneyAmount::fromCents($cashExpectedCents),
            'cash_counted' => MoneyAmount::fromCents($cashCountedCents),
            'cash_difference' => MoneyAmount::fromCents($cashDifferenceCents),
            'open_session_count' => collect($dailyReports)->filter(fn (array $row): bool => $row['session']->status === 'open')->count(),
            'closed_session_count' => collect($dailyReports)->filter(fn (array $row): bool => $row['session']->status === 'closed')->count(),
        ];
    }
}
