<?php

namespace App\Support\Rqc;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Template XLSX impor RQC tanpa kolom foto defect & foto action plan.
 *
 * Sheet aktif ("Data RQC") berisi header + baris contoh. Sheet kedua ("Petunjuk")
 * berisi panduan pengisian dan diabaikan oleh proses impor.
 */
final class RqcTemplateBuilder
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
        'Catatan',
        'Proses',
        'Nama defect',
        'Qty defect',
        'Root cause',
        'Action plan',
        'Durasi stop line',
        'Corrective',
    ];

    /**
     * Contoh bawaan bila database master belum punya setup RQC.
     *
     * @var array<int, array<int, string>>
     */
    public const DEFAULT_EXAMPLE_ROWS = [
        [
            '2026-12-01',
            'Pagi',
            'F1-13',
            'DURAMO SL2 M',
            'Assembly',
            '0903397258',
            'IH8218',
            '500',
            'ROV001',
            '',
            'Cementing',
            'Over cementing',
            '2',
            'Takaran lem terlalu tebal',
            'Bersihkan upper dan setel ulang nozzle',
            '5 menit',
            'Kalibrasi ulang mesin lem',
        ],
        [
            '2026-12-01',
            'Pagi',
            'F1-13',
            'DURAMO SL2 M',
            'Assembly',
            '0903397258',
            'IH8218',
            '500',
            'ROV001',
            '',
            'Pressing',
            '',
            '0',
            '',
            '',
            '',
            '',
        ],
    ];

    /**
     * Indeks kolom 1-based yang diformat sebagai teks.
     *
     * @var array<int, int>
     */
    private const TEXT_COLUMNS = [1, 6, 7, 9];

    /**
     * @var array<int, int>
     */
    private const WIDTHS = [
        13, 14, 12, 22, 16, 18, 14, 11, 18, 22,
        24, 24, 12, 28, 28, 16, 24,
    ];

    /**
     * @var array<int, array{0: string, 1: string}>
     */
    private const INSTRUCTIONS = [
        ['Sheet yang dibaca', 'Impor hanya membaca sheet aktif (sheet pertama, "Data RQC"). Sheet "Petunjuk" diabaikan.'],
        ['Baris header', 'Baris 1 berisi nama kolom. Jangan diubah; pemetaan mengikuti nama kolom, bukan urutan.'],
        ['Kolom wajib sesi', 'Tanggal, Checking Time (Pagi atau Sore), Cell, Model, PO, Roving (NIK atau Nama), dan Proses.'],
        ['Kolom opsional', 'Area (bila kosong diturunkan dari proses), Article, Qty order, Catatan, Durasi stop line, Corrective.'],
        ['Tanpa kolom foto', 'Impor Excel tidak membawa Foto defect maupun Foto action plan (opsional di sistem). Bila perlu, foto dapat dilengkapi lewat menu Edit setelah diimpor.'],
        ['Semua proses ditulis', 'Tulis seluruh proses aktif dari area yang diperiksa. Untuk proses tanpa defect, kosongkan Nama defect dan isi Qty defect dengan 0 (atau kosong).'],
        ['Detail defect wajib', 'Jika Qty defect > 0, kolom Nama defect, Root cause, dan Action plan wajib diisi. Total defect per proses tidak boleh melebihi qty check proses.'],
        ['Penggabungan sesi', 'Baris dengan Roving + Tanggal + Checking Time + Cell yang sama akan digabung menjadi satu sesi RQC.'],
        ['Sesi duplikat (Skip)', 'Jika sesi dengan Roving + Tanggal + Checking Time + Cell yang sama sudah ada di database, sesi tersebut dilewati (skip) dan tidak digandakan.'],
        ['PO otomatis', 'Jika nomor PO belum terdaftar di master, sistem akan otomatis membuatkannya untuk model tersebut. Jika PO sudah ada untuk model lain, baris akan ditolak.'],
        ['Validasi master', 'Roving harus aktif & ditugaskan ke model, Model harus aktif, Cell harus ada di master, serta Proses & Nama defect harus sesuai setup CTQ aktif model.'],
        ['Format tanggal', '2026-12-01, 20261201, 01 Desember 2026, atau 01/12/2026.'],
        ['Format file', 'XLSX (template ini), XLS, atau CSV, maksimal 50 MB.'],
    ];

    /**
     * @param  array<int, string>  $cells
     * @param  array<int, string>  $models
     * @param  array<int, string>  $areas
     * @param  array<int, string>  $rovings
     * @param  array<int, array<int, string>>|null  $exampleRows
     */
    public function __construct(
        private readonly array $cells = [],
        private readonly array $models = [],
        private readonly array $areas = [],
        private readonly array $rovings = [],
        private readonly ?array $exampleRows = null,
    ) {}

    public function write(string $path): void
    {
        $spreadsheet = $this->build();

        try {
            (new Xlsx($spreadsheet))->save($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function build(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;

        $data = $spreadsheet->getActiveSheet();
        $data->setTitle(self::SHEET);
        $this->fillDataSheet($data);
        $this->fillInstructions($spreadsheet->createSheet());

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function fillDataSheet(Worksheet $sheet): Worksheet
    {
        $rows = $this->exampleRows !== null && $this->exampleRows !== []
            ? $this->exampleRows
            : self::DEFAULT_EXAMPLE_ROWS;

        $columns = count(self::HEADER);
        $lastColumn = Coordinate::stringFromColumnIndex($columns);
        $lastRow = count($rows) + 1;

        foreach (self::HEADER as $index => $label) {
            $sheet->setCellValueExplicit([$index + 1, 1], $label, DataType::TYPE_STRING);
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $sheet->setCellValueExplicit(
                    [$columnIndex + 1, $rowIndex + 2],
                    $value,
                    DataType::TYPE_STRING,
                );
            }
        }

        $headerRange = 'A1:'.$lastColumn.'1';
        $tableRange = 'A1:'.$lastColumn.$lastRow;

        $sheet->getStyle($headerRange)->getFont()
            ->setBold(true)
            ->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle($headerRange)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FF1F2937');
        $sheet->getStyle($headerRange)->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->getStyle($tableRange)->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setARGB('FFD1D5DB');

        if ($lastRow > 1) {
            $sheet->getStyle('A2:'.$lastColumn.$lastRow)->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFFFF7ED');
        }

        foreach (self::TEXT_COLUMNS as $column) {
            $letter = Coordinate::stringFromColumnIndex($column);
            $sheet->getStyle($letter.'2:'.$letter.$lastRow)
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        foreach (self::WIDTHS as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))
                ->setWidth($width);
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter($headerRange);

        $this->applyChoices($sheet, 'B', ['Pagi', 'Sore']);
        $this->applyChoices($sheet, 'C', $this->cells);
        $this->applyChoices($sheet, 'D', $this->models);
        $this->applyChoices($sheet, 'E', $this->areas);
        $this->applyChoices($sheet, 'I', $this->rovings);

        return $sheet;
    }

    /**
     * @param  array<int, string>  $values
     */
    private function applyChoices(Worksheet $sheet, string $column, array $values): void
    {
        $values = array_values(array_unique(array_filter(array_map(
            fn (mixed $value): string => trim((string) $value),
            $values,
        ), fn (string $value): bool => $value !== '' && ! str_contains($value, '"'))));

        if ($values === []) {
            return;
        }

        $formula = '"'.implode(',', $values).'"';

        if (mb_strlen($formula) > 250) {
            return;
        }

        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_WARNING);
        $validation->setAllowBlank(true);
        $validation->setShowErrorMessage(true);
        $validation->setErrorTitle('Nilai tidak ada di daftar');
        $validation->setError('Pastikan penulisan sesuai data master agar lolos validasi impor.');
        $validation->setFormula1($formula);

        $sheet->setDataValidation($column.'2:'.$column.'1000', $validation);
    }

    private function fillInstructions(Worksheet $sheet): void
    {
        $sheet->setTitle('Petunjuk');
        $sheet->setCellValue('A1', 'Petunjuk template impor RQC');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->setCellValue('A3', 'Bagian');
        $sheet->setCellValue('B3', 'Keterangan');
        $sheet->getStyle('A3:B3')->getFont()->setBold(true);
        $sheet->getStyle('A3:B3')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE5E7EB');

        $row = 4;

        foreach (self::INSTRUCTIONS as [$label, $description]) {
            $sheet->setCellValue('A'.$row, $label);
            $sheet->setCellValue('B'.$row, $description);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true);
            $row++;
        }

        $lastRow = $row - 1;

        $sheet->getStyle('A3:B'.$lastRow)->getAlignment()
            ->setVertical(Alignment::VERTICAL_TOP)
            ->setWrapText(true);
        $sheet->getStyle('A3:B'.$lastRow)->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)
            ->getColor()->setARGB('FFD1D5DB');
        $sheet->getColumnDimension('A')->setWidth(22);
        $sheet->getColumnDimension('B')->setWidth(110);
    }
}
