<?php

namespace App\Services;

use App\Models\CashSession;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashExcelExportService
{
    public function __construct(private readonly CashReportService $reports) {}

    public function download(CashSession $session): StreamedResponse
    {
        $spreadsheet = $this->make($session);

        return response()->streamDownload(static fn () => (new Xlsx($spreadsheet))->save('php://output'), 'reporte-diario-'.$session->uuid.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function make(CashSession $session): Spreadsheet
    {
        $report = $this->reports->forSession($session);
        $session = $report['session'];
        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->setTitle('Reporte Diario');
        foreach (['A' => 30, 'B' => 22, 'C' => 14, 'D' => 18, 'E' => 18, 'F' => 16, 'G' => 18, 'H' => 14, 'I' => 14, 'J' => 20, 'K' => 20, 'L' => 18, 'M' => 18, 'N' => 14, 'O' => 22] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $sheet->mergeCells('A1:O1');
        $this->text($sheet, 'A1', 'REPORTE DIARIO · '.$session->branch_name_snapshot.' · BOLIVIANOS');
        $sheet->mergeCells('A2:O2');
        $this->text($sheet, 'A2', 'Sucursal '.$session->branch_code_snapshot.' · Caja '.$session->cash_drawer_code_snapshot.' · Fecha '.$session->work_date->format('d/m/Y').' · '.$session->user->name);
        $sheet->mergeCells('A3:O3');
        $this->text($sheet, 'A3', 'Dinero disponible según caja Bs '.MoneyAmount::localized($report['cash_real']).' · Dinero que debemos a clientes Bs '.MoneyAmount::localized($report['pending_totals']['amount']).' · Dinero que falta conseguir Bs '.MoneyAmount::localized($report['cash_to_get']));
        $sheet->mergeCells('A5:O5');
        $this->text($sheet, 'A5', 'COMPRAS DE ORO Y RECIBOS');
        $headers = ['Código (recibo)', 'Cliente', 'Peso total (g)', 'Precio promedio / g (Bs)', 'Subtotal de barras (Bs)', 'Ajustes adicionales (Bs)', 'Total recibo (Bs)', 'Fecha', 'Hora', 'Pago acumulado (g)', 'Pago acumulado (Bs)', 'Pagado (Bs)', 'Pendiente (Bs)', 'Ley promedio ponderada (%)', 'Estado'];
        foreach ($headers as $index => $header) {
            $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).'6', $header);
        }
        $row = 7;
        foreach ($report['bob_receipts'] as $receipt) {
            $codeCell = 'A'.$row;
            $this->text($sheet, $codeCell, $receipt->identifier->code);
            $sheet->getCell($codeCell)->getHyperlink()->setUrl(route('cash-receipts.show', [$session, $receipt]));
            $payment = $report['receipt_running'][$receipt->id];
            $values = [$receipt->customer_name ?? 'Histórico', MoneyAmount::localizedDecimal($receipt->weight_total), MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 0), MoneyAmount::localized($payment['bar_subtotal']), MoneyAmount::localized($payment['adjustment']), MoneyAmount::localized($payment['subtotal']), $receipt->created_at->format('d/m/Y'), $receipt->created_at->format('H:i:s'), MoneyAmount::localizedDecimal($payment['weight']), MoneyAmount::localized($payment['paid_cumulative']), MoneyAmount::localized($payment['paid']), MoneyAmount::localized($payment['pending']), MoneyAmount::localizedDecimal($receipt->gold_purity), $payment['payment_status']];
            foreach ($values as $index => $value) {
                $this->text($sheet, Coordinate::stringFromColumnIndex($index + 2).$row, (string) $value);
            }
            $row++;
        }
        if ($row === 7) {
            $sheet->mergeCells('A7:O7');
            $this->text($sheet, 'A7', 'Sin compras de oro registradas.');
            $row++;
        }
        $sheet->mergeCells('A'.$row.':B'.$row);
        $this->text($sheet, 'A'.$row, 'TOTALES DEL DÍA');
        $this->text($sheet, 'C'.$row, MoneyAmount::localizedDecimal($report['receipt_totals']['weight']).' g');
        $this->text($sheet, 'E'.$row, MoneyAmount::localized($report['receipt_totals']['bar_subtotal']));
        $this->text($sheet, 'F'.$row, MoneyAmount::localized($report['receipt_totals']['adjustments']));
        $this->text($sheet, 'G'.$row, MoneyAmount::localized($report['receipt_totals']['purchase_value']));
        $this->text($sheet, 'L'.$row, MoneyAmount::localized($report['receipt_totals']['paid']));
        $this->text($sheet, 'M'.$row, MoneyAmount::localized($report['receipt_totals']['pending']));
        $this->text($sheet, 'N'.$row, $report['receipt_totals']['average_purity'] !== null ? MoneyAmount::localizedDecimal($report['receipt_totals']['average_purity']).' %' : '—');

        $row += 2;
        $sheet->mergeCells('A'.$row.':J'.$row);
        $this->text($sheet, 'A'.$row, 'CONTROL DE PENDIENTES AL CORTE');
        $row++;
        $pendingHeaders = ['Código', 'Fecha de compra', 'Cliente', 'Sucursal', 'Valor de compra (Bs)', 'Dinero pagado (Bs)', 'Falta pagar (Bs)', 'Estado', 'Último pago', 'Acción'];
        foreach ($pendingHeaders as $index => $header) {
            $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).$row, $header);
        }
        $pendingHeader = $row;
        $row++;
        foreach ($report['pending_receipts'] as $receipt) {
            $codeCell = 'A'.$row;
            $this->text($sheet, $codeCell, $receipt->identifier->code);
            $sheet->getCell($codeCell)->getHyperlink()->setUrl(route('cash-receipts.show', [$receipt->cashSession, $receipt]));
            $values = [
                $receipt->cashSession->work_date->format('d/m/Y'),
                $receipt->customer_name ?? '—',
                $receipt->cashSession->branch_name_snapshot,
                MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total),
                MoneyAmount::localized($receipt->paid_amount),
                MoneyAmount::localized($receipt->remaining_amount),
                $receipt->payment_status,
                $receipt->last_paid_at?->format('d/m/Y H:i') ?? 'Sin pagos',
                'Pagar saldo pendiente',
            ];
            foreach ($values as $index => $value) {
                $this->text($sheet, Coordinate::stringFromColumnIndex($index + 2).$row, (string) $value);
            }
            $sheet->getCell('J'.$row)->getHyperlink()->setUrl(route('cash-receipts.show', [$receipt->cashSession, $receipt]));
            $row++;
        }
        if ($row === $pendingHeader + 1) {
            $sheet->mergeCells('A'.$row.':J'.$row);
            $this->text($sheet, 'A'.$row, 'Sin compras pendientes al corte.');
            $row++;
        }
        $this->text($sheet, 'A'.$row, 'Total pendiente (Bs)');
        $this->text($sheet, 'B'.$row, MoneyAmount::localized($report['pending_totals']['amount']));
        $this->text($sheet, 'C'.$row, 'Compras pendientes');
        $this->text($sheet, 'D'.$row, (string) $report['pending_totals']['count']);
        $row += 2;
        $sheet->mergeCells('A'.$row.':J'.$row);
        $this->text($sheet, 'A'.$row, 'GASTOS Y MOVIMIENTOS DE CAJA · Bs');
        $row++;
        $movementHeader = $row;
        $movementHeaders = ['CÓDIGO', 'FECHA Y HORA', 'DETALLE', 'INGRESO', 'EGRESO', 'ABONOS A COMPRAS PENDIENTES', 'SALDO EN CAJA', 'DINERO RECIBIDO DE OTRA SUCURSAL', 'DINERO ENVIADO A OTRA SUCURSAL', 'OBSERVACIONES'];
        foreach ($movementHeaders as $index => $header) {
            $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).$row, $header);
        }
        $row++;
        foreach ($report['movement_history'] as $entry) {
            $values = [
                $entry['code'],
                $entry['occurred_at']->format('d/m/Y H:i:s'),
                $entry['detail'],
                $entry['income'] !== null ? 'Bs '.MoneyAmount::localized($entry['income']) : '—',
                $entry['expense'] !== null ? 'Bs '.MoneyAmount::localized($entry['expense']) : '—',
                $entry['installment_payment'] !== null ? 'Bs '.MoneyAmount::localized($entry['installment_payment']) : '—',
                'Bs '.MoneyAmount::localized($entry['balance']),
                $entry['received_branch'] ?? '—',
                $entry['sent_branch'] ?? '—',
                $entry['observations'] ?? '—',
            ];
            foreach ($values as $index => $value) {
                $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).$row, (string) $value);
            }
            $row++;
        }
        if ($row === $movementHeader + 1) {
            $sheet->mergeCells('A'.$row.':J'.$row);
            $this->text($sheet, 'A'.$row, 'Sin gastos ni movimientos de caja.');
            $row++;
        }
        $row += 1;
        $sheet->mergeCells('A'.$row.':G'.$row);
        $this->text($sheet, 'A'.$row, 'RESUMEN Y CIERRE');
        $row++;
        $bob = $report['balances']['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'];
        foreach ([['Saldo inicial (Bs)', $bob['opening']], ['Subtotal de barras (Bs)', $report['receipt_totals']['bar_subtotal']], ['Ajustes adicionales acumulados (Bs)', $report['receipt_totals']['adjustments']], ['Total comprado hoy (Bs)', $report['receipt_totals']['purchase_value']], ['Pagos realizados hoy desde caja (Bs)', $report['receipt_totals']['paid']], ['Pagos acumulados al corte (Bs)', $report['pending_totals']['paid_accumulated']], ['Pendiente de compras del día (Bs)', $report['receipt_totals']['pending']], ['Dinero que debemos a clientes (Bs)', $report['pending_totals']['amount']], ['Dinero que falta conseguir (Bs)', $report['cash_to_get']], ['Dinero disponible según caja (Bs)', $report['cash_real']], ['Otros ingresos (Bs)', $report['manual_totals']['income']], ['Otros egresos (Bs)', $report['manual_totals']['expense']], ['Recibido de sucursales (Bs)', $report['transfer_totals']['received']], ['Enviado a sucursales (Bs)', $report['transfer_totals']['sent']], ['Saldo teórico (Bs)', $bob['theoretical']]] as [$label, $value]) {
            $this->text($sheet, 'A'.$row, $label);
            $this->text($sheet, 'B'.$row, MoneyAmount::localized($value));
            $row++;
        }
        $this->text($sheet, 'A'.$row, 'Gramos comprados');
        $this->text($sheet, 'B'.$row, MoneyAmount::localizedDecimal($report['receipt_totals']['weight']).' g');
        $row++;
        $count = $session->counts->firstWhere('currency_code', 'BOB');
        if ($count) {
            $this->text($sheet, 'A'.$row, 'Efectivo contado (Bs)');
            $this->text($sheet, 'B'.$row, MoneyAmount::localized($count->counted_amount));
            $row++;
            $this->text($sheet, 'A'.$row, 'Diferencia (Bs)');
            $this->text($sheet, 'B'.$row, MoneyAmount::localized($count->difference_amount));
            $row++;
            if (is_array($count->denomination_counts)) {
                $denominations = ['10' => ['Billete Bs 10', 1000], '20' => ['Billete Bs 20', 2000], '50' => ['Billete Bs 50', 5000], '100' => ['Billete Bs 100', 10000], '200' => ['Billete Bs 200', 20000], '1' => ['Moneda Bs 1', 100], '2' => ['Moneda Bs 2', 200], '5' => ['Moneda Bs 5', 500]];
                $bundleCounts = $count->denomination_bundles ?? [];
                $notesCents = 0;
                $coinsCents = 0;
                foreach (['Denominación', 'Sueltos', 'Fajos', 'Paquetes', 'Total piezas', 'TOTAL (BS)'] as $columnIndex => $header) {
                    $this->text($sheet, Coordinate::stringFromColumnIndex($columnIndex + 1).$row, $header);
                }
                $row++;
                foreach ($denominations as $key => [$label,$unitCents]) {
                    $quantity = (int) ($count->denomination_counts[$key] ?? 0);
                    $breakdown = $bundleCounts[$key] ?? null;
                    $manualCount = (int) ($breakdown['manual'] ?? $quantity);
                    $isBill = in_array((string) $key, ['10', '20', '50', '100', '200'], true);
                    $amountCents = $unitCents * $quantity;
                    if ($isBill) {
                        $notesCents += $amountCents;
                    } else {
                        $coinsCents += $amountCents;
                    }
                    $values = [
                        $label,
                        (string) $manualCount,
                        $isBill ? (string) ($breakdown['fajos'] ?? 0) : '—',
                        $isBill ? (string) ($breakdown['paquetes'] ?? 0) : '—',
                        (string) $quantity,
                        MoneyAmount::localized(MoneyAmount::fromCents($amountCents)),
                    ];
                    foreach ($values as $columnIndex => $value) {
                        $this->text($sheet, Coordinate::stringFromColumnIndex($columnIndex + 1).$row, $value);
                    }
                    $row++;
                }
                foreach ([['Subtotal billetes (Bs)', $notesCents], ['Subtotal monedas (Bs)', $coinsCents], ['Total contado por denominación (Bs)', $notesCents + $coinsCents]] as [$label, $amountCents]) {
                    $this->text($sheet, 'A'.$row, $label);
                    $this->text($sheet, 'B'.$row, MoneyAmount::localized(MoneyAmount::fromCents($amountCents)));
                    $row++;
                }
            }
        }
        if ($report['legacy_receipts']->isNotEmpty()) {
            $row += 1;
            $sheet->mergeCells('A'.$row.':F'.$row);
            $this->text($sheet, 'A'.$row, 'HISTÓRICOS FUERA DE LA POLÍTICA ACTUAL · SOLO AUDITORÍA');
            $row++;
            foreach ($report['legacy_receipts'] as $receipt) {
                $this->text($sheet, 'A'.$row, $receipt->identifier->code);
                $sheet->getCell('A'.$row)->getHyperlink()->setUrl(route('cash-receipts.show', [$session, $receipt]));
                $this->text($sheet, 'B'.$row, $receipt->operation_type);
                $this->text($sheet, 'C'.$row, $receipt->created_at->format('d/m/Y H:i'));
                $this->text($sheet, 'D'.$row, MoneyAmount::localizedDecimal($receipt->weight_total));
                $this->text($sheet, 'E'.$row, MoneyAmount::localized($receipt->cancelled_total));
                $this->text($sheet, 'F'.$row, $receipt->currency_code);
                $row++;
            }
        }
        if ($count) {
            $row += 2;
            foreach ([['Entrega', $count->handed_by_name.' · CI '.$count->handed_by_document], ['Recepción', $count->received_by_name.' · CI '.$count->received_by_document], ['Sello', '________________________________'], ['Observaciones', $session->close_observations ?? '—']] as [$label,$value]) {
                $this->text($sheet, 'A'.$row, $label);
                $sheet->mergeCells('B'.$row.':F'.$row);
                $this->text($sheet, 'B'.$row, $value);
                $row++;
            }
        }
        $sheet->getStyle('A1:N1')->applyFromArray(['font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '292524']], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
        foreach ([6 => 'N', $pendingHeader => 'J', $movementHeader => 'J'] as $headerRow => $lastColumn) {
            $sheet->getStyle('A'.$headerRow.':'.$lastColumn.$headerRow)->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E7E5E4']], 'alignment' => ['wrapText' => true], 'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN]]]);
        }
        $sheet->getStyle('A1:N'.$row)->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->freezePane('A7');
        $sheet->getParent()->getProperties()->setCreator('Sistema Don Bryan')->setTitle('Reporte Diario '.$session->work_date->format('d/m/Y'));

        return $sheet->getParent();
    }

    private function text(Worksheet $sheet, string $cell, string $value): void
    {
        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }
}
