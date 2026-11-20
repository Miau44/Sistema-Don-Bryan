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
        foreach (['A' => 30, 'B' => 22, 'C' => 22, 'D' => 14, 'E' => 18, 'F' => 18, 'G' => 14, 'H' => 12, 'I' => 20, 'J' => 20, 'K' => 14] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $sheet->mergeCells('A1:K1');
        $this->text($sheet, 'A1', 'REPORTE DIARIO · '.$session->branch_name_snapshot.' · BOLIVIANOS');
        $sheet->mergeCells('A2:K2');
        $this->text($sheet, 'A2', 'Sucursal '.$session->branch_code_snapshot.' · Caja '.$session->cash_drawer_code_snapshot.' · Fecha '.$session->work_date->format('d/m/Y').' · '.$session->user->name);
        $sheet->mergeCells('A3:K3');
        $this->text($sheet, 'A3', 'Saldo inicial Bs '.MoneyAmount::localized($report['balances']['BOB']['opening'] ?? '0.00').' · Saldo teórico Bs '.MoneyAmount::localized($report['balances']['BOB']['theoretical'] ?? '0.00').' · Estado '.($session->status === 'open' ? 'Abierta' : 'Cerrada'));
        $sheet->mergeCells('A5:K5');
        $this->text($sheet, 'A5', 'COMPRAS DE ORO Y RECIBOS');
        $headers = ['Código (recibo)', 'Cliente', 'Procedencia', 'Peso (g)', 'Precio / g (Bs)', 'Subtotal (Bs)', 'Fecha', 'Hora', 'Acumulado gramos', 'Acumulado pagado (Bs)', 'Ley (%)'];
        foreach ($headers as $index => $header) {
            $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).'6', $header);
        }
        $row = 7;
        foreach ($report['bob_receipts'] as $receipt) {
            $codeCell = 'A'.$row;
            $this->text($sheet, $codeCell, $receipt->identifier->code);
            $sheet->getCell($codeCell)->getHyperlink()->setUrl(route('cash-receipts.show', [$session, $receipt]));
            $values = [$receipt->customer_name ?? 'Histórico', $receipt->origin ?? '—', MoneyAmount::localizedDecimal($receipt->weight_total), MoneyAmount::localizedRoundedDecimal($receipt->price_per_gram, 2), MoneyAmount::localized($receipt->subtotal ?? $receipt->cancelled_total), $receipt->created_at->format('d/m/Y'), $receipt->created_at->format('H:i:s'), MoneyAmount::localizedDecimal($report['receipt_running'][$receipt->id]['weight']), MoneyAmount::localized($report['receipt_running'][$receipt->id]['paid']), MoneyAmount::localizedDecimal($receipt->gold_purity)];
            foreach ($values as $index => $value) {
                $this->text($sheet, Coordinate::stringFromColumnIndex($index + 2).$row, (string) $value);
            }
            $row++;
        }
        if ($row === 7) {
            $sheet->mergeCells('A7:K7');
            $this->text($sheet, 'A7', 'Sin compras de oro registradas.');
            $row++;
        }
        $sheet->mergeCells('A'.$row.':C'.$row);
        $this->text($sheet, 'A'.$row, 'TOTALES DEL DÍA');
        $this->text($sheet, 'D'.$row, MoneyAmount::localizedDecimal($report['receipt_totals']['weight']).' g');
        $this->text($sheet, 'F'.$row, MoneyAmount::localized($report['receipt_totals']['paid']));
        $row += 2;
        $sheet->mergeCells('A'.$row.':G'.$row);
        $this->text($sheet, 'A'.$row, 'GASTOS Y MOVIMIENTOS DE CAJA · Bs');
        $row++;
        foreach (['Código', 'Fecha/hora', 'Concepto', 'Ingreso (Bs)', 'Egreso (Bs)', 'Saldo (Bs)', 'Responsable'] as $index => $header) {
            $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).$row, $header);
        }
        $movementHeader = $row++;
        foreach ($report['cash_movements'] as $movement) {
            $values = ['MOV-'.str_pad((string) $movement->id, 8, '0', STR_PAD_LEFT), $movement->occurred_at->format('d/m/Y H:i:s'), $movement->concept, $movement->direction === 'income' ? MoneyAmount::localized($movement->amount) : '—', $movement->direction === 'expense' ? MoneyAmount::localized($movement->amount) : '—', MoneyAmount::localized($report['movement_balances'][$movement->id]), $movement->createdBy->name];
            foreach ($values as $index => $value) {
                $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).$row, (string) $value);
            }
            $row++;
        }
        if ($row === $movementHeader + 1) {
            $sheet->mergeCells('A'.$row.':G'.$row);
            $this->text($sheet, 'A'.$row, 'Sin movimientos manuales. Los recibos ya aparecen arriba.');
            $row++;
        }
        $row += 1;
        $sheet->mergeCells('A'.$row.':G'.$row);
        $this->text($sheet, 'A'.$row, 'RESUMEN Y CIERRE');
        $row++;
        $bob = $report['balances']['BOB'] ?? ['opening' => '0.00', 'income' => '0.00', 'expense' => '0.00', 'theoretical' => '0.00'];
        foreach ([['Saldo inicial (Bs)', $bob['opening']], ['Compras pagadas (Bs)', $report['receipt_totals']['paid']], ['Otros ingresos (Bs)', $report['manual_totals']['income']], ['Otros egresos (Bs)', $report['manual_totals']['expense']], ['Recibido de sucursales (Bs)', $report['transfer_totals']['received']], ['Enviado a sucursales (Bs)', $report['transfer_totals']['sent']], ['Saldo teórico (Bs)', $bob['theoretical']]] as [$label, $value]) {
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
                $denominations = ['10' => ['Billete Bs 10', 1000], '20' => ['Billete Bs 20', 2000], '50' => ['Billete Bs 50', 5000], '100' => ['Billete Bs 100', 10000], '200' => ['Billete Bs 200', 20000], '0_5' => ['Moneda Bs 0,50', 50], '1' => ['Moneda Bs 1', 100], '2' => ['Moneda Bs 2', 200], '5' => ['Moneda Bs 5', 500]];
                $notesCents = 0;
                $coinsCents = 0;
                foreach ($denominations as $key => [$label,$unitCents]) {
                    $quantity = (int) ($count->denomination_counts[$key] ?? 0);
                    $amountCents = $unitCents * $quantity;
                    if (in_array($key, ['10', '20', '50', '100', '200'], true)) {
                        $notesCents += $amountCents;
                    } else {
                        $coinsCents += $amountCents;
                    }
                    $this->text($sheet, 'A'.$row, $label);
                    $this->text($sheet, 'B'.$row, (string) $quantity);
                    $this->text($sheet, 'C'.$row, MoneyAmount::localized(MoneyAmount::fromCents($amountCents)));
                    $row++;
                }
                $this->text($sheet, 'A'.$row, 'Subtotal billetes (Bs)');
                $this->text($sheet, 'B'.$row, MoneyAmount::localized(MoneyAmount::fromCents($notesCents)));
                $row++;
                $this->text($sheet, 'A'.$row, 'Subtotal monedas (Bs)');
                $this->text($sheet, 'B'.$row, MoneyAmount::localized(MoneyAmount::fromCents($coinsCents)));
                $row++;
                $this->text($sheet, 'A'.$row, 'Total contado por denominación (Bs)');
                $this->text($sheet, 'B'.$row, MoneyAmount::localized(MoneyAmount::fromCents($notesCents + $coinsCents)));
                $row++;
            }
        }
        $historicCounts = $session->counts->where('currency_code', '!=', 'BOB');
        if ($historicCounts->isNotEmpty()) {
            $row += 1;
            $this->text($sheet, 'A'.$row, 'CIERRES HISTÓRICOS EN OTRAS MONEDAS · AUDITORÍA');
            $row++;
            foreach ($historicCounts as $historicCount) {
                $this->text($sheet, 'A'.$row, $historicCount->currency_code);
                $this->text($sheet, 'B'.$row, 'Teórico '.MoneyAmount::localized($historicCount->theoretical_amount));
                $this->text($sheet, 'C'.$row, 'Contado '.MoneyAmount::localized($historicCount->counted_amount));
                $this->text($sheet, 'D'.$row, 'Diferencia '.MoneyAmount::localized($historicCount->difference_amount));
                $row++;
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
        $row += 1;
        $sheet->mergeCells('A'.$row.':H'.$row);
        $this->text($sheet, 'A'.$row, 'DECLARACIONES DE TRASLADOS · PENDIENTES HASTA CONFIRMACIÓN');
        $row++;
        $transferHeader = $row;
        foreach (['Fecha/hora', 'Movimiento', 'Origen', 'Destino', 'Concepto', 'Importe (Bs)', 'Referencia', 'Estado'] as $index => $header) {
            $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).$row, $header);
        }
        $row++;
        foreach ($report['transfer_requests'] as $transfer) {
            $counterpartyName = $transfer->counterparty_branch_name ?: $transfer->counterpartyBranch->name;
            $origin = $transfer->direction === 'send' ? $session->branch_name_snapshot : $counterpartyName;
            $destination = $transfer->direction === 'send' ? $counterpartyName : $session->branch_name_snapshot;
            $status = ['pending' => 'Pendiente de contraparte', 'matched' => 'Conciliado · espera gerencia', 'confirmed' => 'Confirmado', 'rejected' => 'Rechazado'][$transfer->status] ?? $transfer->status;
            $values = [$transfer->created_at->format('d/m/Y H:i:s'), $transfer->direction === 'send' ? 'Dinero enviado' : 'Dinero recibido', $origin, $destination, $transfer->concept ?? '—', MoneyAmount::localized($transfer->amount), $transfer->reference ?: '—', $status];
            foreach ($values as $index => $value) {
                $this->text($sheet, Coordinate::stringFromColumnIndex($index + 1).$row, (string) $value);
            }
            $row++;
        }
        if ($row === $transferHeader + 1) {
            $sheet->mergeCells('A'.$row.':H'.$row);
            $this->text($sheet, 'A'.$row, 'Sin declaraciones de traslado.');
            $row++;
        }
        $sheet->getStyle('A1:K1')->applyFromArray(['font' => ['bold' => true, 'size' => 15, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '292524']], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
        foreach ([6 => 'K', $movementHeader => 'G', $transferHeader => 'H'] as $headerRow => $lastColumn) {
            $sheet->getStyle('A'.$headerRow.':'.$lastColumn.$headerRow)->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E7E5E4']], 'alignment' => ['wrapText' => true], 'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN]]]);
        }
        $sheet->getStyle('A1:K'.$row)->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->freezePane('A7');
        $sheet->getParent()->getProperties()->setCreator('Sistema Don Bryan')->setTitle('Reporte Diario '.$session->work_date->format('d/m/Y'));

        return $sheet->getParent();
    }

    private function text(Worksheet $sheet, string $cell, string $value): void
    {
        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }
}
