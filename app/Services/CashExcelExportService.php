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
        $filename = 'reporte-diario-'.$session->uuid.'.xlsx';

        return response()->streamDownload(
            static fn () => (new Xlsx($spreadsheet))->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function make(CashSession $session): Spreadsheet
    {
        $report = $this->reports->forSession($session);
        $session = $report['session'];
        $sheet = (new Spreadsheet)->getActiveSheet();
        $sheet->setTitle('Reporte Diario');
        $sheet->getDefaultColumnDimension()->setWidth(15);
        $sheet->getColumnDimension('A')->setWidth(34);
        $sheet->getColumnDimension('B')->setWidth(15);
        $sheet->getColumnDimension('C')->setWidth(17);
        $sheet->getColumnDimension('D')->setWidth(19);
        $sheet->getColumnDimension('E')->setWidth(14);
        $sheet->getColumnDimension('F')->setWidth(10);
        $sheet->getColumnDimension('G')->setWidth(20);
        $sheet->getColumnDimension('H')->setWidth(23);
        $sheet->getColumnDimension('I')->setWidth(13);
        $sheet->getColumnDimension('J')->setWidth(19);
        $sheet->getColumnDimension('K')->setWidth(19);
        $sheet->getColumnDimension('L')->setWidth(19);
        $sheet->getColumnDimension('M')->setWidth(12);
        $sheet->getColumnDimension('N')->setWidth(14);
        $sheet->getColumnDimension('O')->setWidth(18);
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(7, 7);
        $sheet->getPageMargins()->setTop(0.35)->setBottom(0.45)->setLeft(0.25)->setRight(0.25);
        $sheet->freezePane('A8');

        $sheet->mergeCells('A1:O1');
        $sheet->setCellValue('A1', 'REPORTE DIARIO DE TRABAJADORES · '.$session->branch_name_snapshot);
        $sheet->mergeCells('A2:O2');
        $sheet->setCellValue('A2', 'Sucursal '.$session->branch_code_snapshot.' · Caja '.$session->cash_drawer_code_snapshot.' · Fecha '.$session->work_date->format('d/m/Y').' · '.($session->status === 'closed' ? 'Cerrada' : 'Abierta'));
        $sheet->mergeCells('A3:O3');
        $sheet->setCellValue('A3', 'Responsable: '.$session->user->name.' · Apertura: '.$session->opened_at->format('d/m/Y H:i').' · Jornada '.$session->uuid);
        $sheet->mergeCells('A4:O4');
        $openingSummary = [];
        foreach ($report['balances'] as $currency => $amounts) {
            $openingSummary[] = 'Saldo inicial '.$currency.' '.$amounts['opening'];
        }
        $sheet->setCellValue('A4', implode(' · ', $openingSummary));
        $sheet->mergeCells('A5:O5');
        $sheet->setCellValue('A5', 'Día: '.$session->work_date->locale('es')->translatedFormat('l').' · Código de ruta: '.$session->branch_code_snapshot);

        $sheet->mergeCells('A6:O6');
        $sheet->setCellValue('A6', 'OPERACIONES Y RECIBOS INTERNOS');
        $headers = [
            'Código (abrir recibo)', 'Peso total (g)', 'Precio / g', 'Cancelado total', 'Fecha', 'Hora',
            'Pago acu/gr', 'Pago acu/din', 'Ley (%)', 'Entradas en BOB', 'Salidas en BOB', 'Saldo en moneda', 'Moneda', 'Tipo', 'Movimiento',
        ];
        foreach ($headers as $offset => $header) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($offset + 1).'7', $header);
        }

        $row = 8;
        foreach ($report['receipts'] as $receipt) {
            $movement = $receipt->cashMovement;
            $codeCell = 'A'.$row;
            $sheet->setCellValueExplicit($codeCell, $receipt->identifier->code, DataType::TYPE_STRING);
            $sheet->getCell($codeCell)->getHyperlink()->setUrl(route('cash-receipts.show', [$session, $receipt]));
            $this->text($sheet, 'B'.$row, $receipt->weight_total);
            $this->text($sheet, 'C'.$row, $receipt->price_per_gram);
            $this->text($sheet, 'D'.$row, $receipt->cancelled_total);
            $this->text($sheet, 'E'.$row, $receipt->created_at->format('d/m/Y'));
            $this->text($sheet, 'F'.$row, $receipt->created_at->format('H:i:s'));
            $this->text($sheet, 'G'.$row, 'Pendiente de definición');
            $this->text($sheet, 'H'.$row, 'Pendiente de definición');
            $this->text($sheet, 'I'.$row, $receipt->gold_purity);
            $this->text($sheet, 'J'.$row, $receipt->currency_code === 'BOB' && $movement?->direction === 'income' ? $receipt->cancelled_total : '');
            $this->text($sheet, 'K'.$row, $receipt->currency_code === 'BOB' && $movement?->direction === 'expense' ? $receipt->cancelled_total : '');
            $this->text($sheet, 'L'.$row, $movement ? ($report['movement_balances'][$movement->id] ?? '—') : '—');
            $this->text($sheet, 'M'.$row, $receipt->currency_code);
            $this->text($sheet, 'N'.$row, $receipt->operation_type === 'sale' ? 'Venta' : 'Compra');
            $this->text($sheet, 'O'.$row, $movement?->direction === 'income' ? 'Ingreso' : 'Egreso');
            $row++;
        }

        if ($row === 8) {
            $sheet->mergeCells('A8:O8');
            $sheet->setCellValue('A8', 'Sin recibos registrados en esta jornada.');
            $row++;
        }
        $receiptEndRow = $row - 1;
        $this->styleTable($sheet, 7, $receiptEndRow, 'A', 'O');

        $row += 1;
        $this->section($sheet, $row, 'RESUMEN FINANCIERO POR MONEDA', 'G');
        $row++;
        $summaryHeaders = ['Moneda', 'Saldo inicial', 'Entradas', 'Salidas', 'Saldo teórico', 'Efectivo contado', 'Diferencia'];
        foreach ($summaryHeaders as $offset => $header) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($offset + 1).$row, $header);
        }
        $summaryHeaderRow = $row;
        $row++;
        foreach ($report['balances'] as $currency => $amounts) {
            $count = $session->counts->firstWhere('currency_code', $currency);
            $this->text($sheet, 'A'.$row, $currency);
            $this->text($sheet, 'B'.$row, $amounts['opening']);
            $this->text($sheet, 'C'.$row, $report['totals'][$currency]['income']);
            $this->text($sheet, 'D'.$row, $report['totals'][$currency]['expense']);
            $this->text($sheet, 'E'.$row, $amounts['theoretical']);
            $this->text($sheet, 'F'.$row, $count?->counted_amount ?? 'Pendiente de cierre');
            $this->text($sheet, 'G'.$row, $count?->difference_amount ?? 'Pendiente de cierre');
            $row++;
        }
        $this->styleTable($sheet, $summaryHeaderRow, $row - 1, 'A', 'G');

        $row += 1;
        $this->section($sheet, $row, 'GASTOS Y MOVIMIENTOS DE CAJA', 'O');
        $row++;
        $movementHeaders = ['Código', 'Fecha y hora', 'Detalle', 'Tipo', 'Moneda', 'Ingreso', 'Egreso', 'Saldo', 'Recibido otra sucursal', 'Enviado otra sucursal', 'Referencia', 'Responsable', 'Observaciones', 'Origen', 'ID origen'];
        foreach ($movementHeaders as $offset => $header) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($offset + 1).$row, $header);
        }
        $movementHeaderRow = $row;
        $row++;
        foreach ($report['cash_movements'] as $movement) {
            $this->text($sheet, 'A'.$row, 'MOV-'.str_pad((string) $movement->id, 8, '0', STR_PAD_LEFT));
            $this->text($sheet, 'B'.$row, $movement->occurred_at->format('d/m/Y H:i:s'));
            $this->text($sheet, 'C'.$row, $movement->concept);
            $this->text($sheet, 'D'.$row, $movement->direction === 'income' ? 'Ingreso' : 'Egreso');
            $this->text($sheet, 'E'.$row, $movement->currency_code);
            $this->text($sheet, 'F'.$row, $movement->direction === 'income' ? $movement->amount : '—');
            $this->text($sheet, 'G'.$row, $movement->direction === 'expense' ? $movement->amount : '—');
            $this->text($sheet, 'H'.$row, $report['movement_balances'][$movement->id]);
            $this->text($sheet, 'I'.$row, 'Disponible desde etapa 5');
            $this->text($sheet, 'J'.$row, 'Disponible desde etapa 5');
            $this->text($sheet, 'K'.$row, $movement->reference ?? '—');
            $this->text($sheet, 'L'.$row, $movement->createdBy->name);
            $this->text($sheet, 'M'.$row, $movement->concept);
            $this->text($sheet, 'N'.$row, $movement->source_type ?? '—');
            $this->text($sheet, 'O'.$row, $movement->source_id ?? '—');
            $row++;
        }
        if ($row === $movementHeaderRow + 1) {
            $sheet->mergeCells('A'.$row.':O'.$row);
            $sheet->setCellValue('A'.$row, 'Sin movimientos manuales. Los recibos aparecen en la sección de operaciones.');
            $row++;
        }
        $this->styleTable($sheet, $movementHeaderRow, $row - 1, 'A', 'O');

        $row += 1;
        $this->section($sheet, $row, 'SECCIONES INFERIORES DEL FORMATO ORIGINAL', 'O');
        $row++;
        $receiptCodes = $report['receipts']->map(fn ($receipt) => $receipt->identifier->code);
        $details = [
            ['Código inicial / final', $receiptCodes->isNotEmpty() ? $receiptCodes->first().' / '.$receiptCodes->last() : 'Sin recibos'],
            ['Peso establecido total', 'Pendiente de definición del propietario'],
            ['Promedio de ley', 'Pendiente de fórmula del propietario'],
            ['Inversión', 'Pendiente de fórmula del propietario'],
            ['Pago acumulado por gramo', 'Pendiente de fórmula del propietario'],
            ['Pago acumulado en dinero', 'Pendiente de fórmula del propietario'],
            ['Ley establecida / onza establecida / onza fina', 'Pendiente de definición del propietario'],
            ['Código de hoja', $session->uuid],
            ['Estado de jornada', $session->status === 'closed' ? 'Cerrada' : 'Abierta'],
            ['Fecha de cierre', $session->closed_at?->format('d/m/Y') ?? 'Pendiente de cierre'],
            ['Hora de cierre', $session->closed_at?->format('H:i') ?? 'Pendiente de cierre'],
            ['Responsable', $session->user->name],
            ['Código de observación', 'Pendiente de definición'],
            ['Observaciones de cierre', $session->close_observations ?? 'Sin observaciones'],
            ['CI del responsable', 'No registrado'],
            ['Firma de aceptación', '____________________________________________'],
            ['Sello / ticket', 'Espacio para sello · ticket pendiente de definición'],
        ];
        foreach ($details as [$label, $value]) {
            $sheet->mergeCells('A'.$row.':D'.$row);
            $sheet->mergeCells('E'.$row.':O'.$row);
            $this->text($sheet, 'A'.$row, $label);
            $this->text($sheet, 'E'.$row, $value);
            $row++;
        }

        $sheet->getStyle('A1:O1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '292524']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getStyle('A2:O4')->getFont()->setSize(10);
        $sheet->getStyle('A6:O6')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '92400E']],
        ]);
        $finalRow = $row - 1;
        $sheet->getStyle('A'.$finalRow.':O'.$finalRow)->getAlignment()->setWrapText(true);
        $spreadsheet = $sheet->getParent();
        $spreadsheet->getProperties()
            ->setCreator('Sistema Don Bryan')
            ->setTitle('Reporte Diario '.$session->work_date->format('d/m/Y'))
            ->setSubject('Operaciones, caja y cierre por jornada');

        return $spreadsheet;
    }

    private function text(Worksheet $sheet, string $cell, string $value): void
    {
        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }

    private function section(Worksheet $sheet, int $row, string $title, string $lastColumn): void
    {
        $sheet->mergeCells('A'.$row.':'.$lastColumn.$row);
        $sheet->setCellValue('A'.$row, $title);
        $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '92400E']],
        ]);
    }

    private function styleTable(Worksheet $sheet, int $headerRow, int $lastRow, string $firstColumn, string $lastColumn): void
    {
        $sheet->getStyle($firstColumn.$headerRow.':'.$lastColumn.$headerRow)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '292524']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E7E5E4']],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'A8A29E']]],
        ]);
        if ($lastRow > $headerRow) {
            $sheet->getStyle($firstColumn.($headerRow + 1).':'.$lastColumn.$lastRow)->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        }
    }
}
