<?php

namespace App\Support\Rqc;

use App\Models\RqcInspection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Ekspor riwayat input RQC ke file XLSX.
 *
 * Struktur kolom sejajar dengan ekspor CSV: satu baris per defect, dan satu
 * baris per proses bila proses tidak punya defect. Kolom teks (Tanggal, PO,
 * Article) ditulis sebagai string eksplisit agar tidak berubah di Excel.
 */
final class RqcExportBuilder
{
    public const SHEET = 'Data RQC';

    /**
     * @var array<int, string>
     */
    public const HEADER = [
        'Tanggal',
        'Checking Time',
        'Cell',
        'Model',
        'Area',
        'PO',
        'Article',
        'Qty order',
        'Roving',
        'Diinput oleh',
        'Total defect',
        'Sampel (pcs)',
        'Defect rate (%)',
        'Pass rate (%)',
        'Catatan',
        'Proses',
        'Tipe CTQ',
        'Qty check',
        'Qty defect',
        'Nama defect',
        'Qty per defect',
        'Root cause',
        'Action plan',
        'Durasi stop line',
        'Corrective',
        'Foto defect',
        'Foto action plan',
    ];

    /**
     * Indeks kolom 1-based yang diformat sebagai teks.
     *
     * @var array<int, int>
     */
    private const TEXT_COLUMNS = [1, 6, 7];

    /**
     * Indeks kolom 1-based yang bernilai integer.
     *
     * @var array<int, int>
     */
    private const INT_COLUMNS = [8, 11, 12, 18, 19, 21];

    /**
     * Indeks kolom 1-based yang bernilai angka desimal 2 digit.
     *
     * @var array<int, int>
     */
    private const FLOAT_COLUMNS = [13, 14];

    /**
     * @var array<int, int>
     */
    private const WIDTHS = [
        12, 14, 12, 22, 18, 18, 14, 11, 18, 18,
        12, 13, 15, 14, 24, 24, 16, 11, 11, 24,
        14, 26, 26, 16, 24, 24, 24,
    ];

    /**
     * @param  iterable<int, RqcInspection>  $inspections
     */
    public function write(iterable $inspections, string $path): void
    {
        $spreadsheet = $this->build($inspections);

        try {
            (new Xlsx($spreadsheet))->save($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @param  iterable<int, RqcInspection>  $inspections
     */
    public function build(iterable $inspections): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET);

        foreach (self::HEADER as $index => $label) {
            $sheet->setCellValueExplicit([$index + 1, 1], $label, DataType::TYPE_STRING);
        }

        $rowNumber = 2;

        foreach ($inspections as $inspection) {
            $header = [
                $inspection->inspected_date?->format('Y-m-d') ?? '',
                RqcInspection::checkingTimeOptions()[$inspection->checking_time] ?? (string) $inspection->checking_time,
                $inspection->cell?->name ?? '',
                $inspection->model?->name ?? '',
                $inspection->areas->pluck('name')->implode(', '),
                $inspection->purchaseOrder?->po_number ?? '',
                $inspection->purchaseOrder?->article ?? '',
                $inspection->purchaseOrder?->qty_order,
                $inspection->user?->name ?? '',
                $inspection->createdBy?->name ?? '',
                $inspection->total_defect,
                $inspection->sample_size,
                round($inspection->defect_rate * 100, 2),
                round($inspection->pass_rate * 100, 2),
                $inspection->note ?? '',
            ];

            foreach ($inspection->items as $item) {
                $itemRow = [
                    $item->process?->name ?? '',
                    $item->ctqType?->name ?? '',
                    $item->qty_check,
                    $item->qty_defect,
                ];

                if ($item->defects->isEmpty()) {
                    $this->writeRow($sheet, $rowNumber, [
                        ...$header,
                        ...$itemRow,
                        '',
                        null,
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                    ]);
                    $rowNumber++;

                    continue;
                }

                foreach ($item->defects as $defect) {
                    $this->writeRow($sheet, $rowNumber, [
                        ...$header,
                        ...$itemRow,
                        $defect->processDefect?->name ?? '',
                        $defect->qty,
                        $defect->root_cause ?? '',
                        $defect->action_plan ?? '',
                        $defect->stop_line_duration ?? '',
                        $defect->corrective ?? '',
                        $defect->photo ?? '',
                        $defect->photo_action_plan ?? '',
                    ]);
                    $rowNumber++;
                }
            }
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count(self::HEADER));
        $lastRow = max(1, $rowNumber - 1);
        $headerRange = 'A1:'.$lastColumn.'1';

        $sheet->getStyle($headerRange)->getFont()
            ->setBold(true)
            ->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle($headerRange)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FF1F2937');
        $sheet->getStyle($headerRange)->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->getStyle('A1:'.$lastColumn.$lastRow)->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setARGB('FFD1D5DB');

        if ($lastRow > 1) {
            foreach (self::TEXT_COLUMNS as $column) {
                $letter = Coordinate::stringFromColumnIndex($column);
                $sheet->getStyle($letter.'2:'.$letter.$lastRow)
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_TEXT);
            }

            foreach (self::FLOAT_COLUMNS as $column) {
                $letter = Coordinate::stringFromColumnIndex($column);
                $sheet->getStyle($letter.'2:'.$letter.$lastRow)
                    ->getNumberFormat()
                    ->setFormatCode('0.00');
            }
        }

        foreach (self::WIDTHS as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))
                ->setWidth($width);
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter($headerRange);

        return $spreadsheet;
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function writeRow(Worksheet $sheet, int $rowNumber, array $values): void
    {
        foreach ($values as $index => $value) {
            $column = $index + 1;

            if ($value === null || $value === '') {
                continue;
            }

            if (in_array($column, self::INT_COLUMNS, true)) {
                $sheet->setCellValueExplicit([$column, $rowNumber], (int) $value, DataType::TYPE_NUMERIC);
            } elseif (in_array($column, self::FLOAT_COLUMNS, true)) {
                $sheet->setCellValueExplicit([$column, $rowNumber], (float) $value, DataType::TYPE_NUMERIC);
            } else {
                $sheet->setCellValueExplicit([$column, $rowNumber], (string) $value, DataType::TYPE_STRING);
            }
        }
    }
}
