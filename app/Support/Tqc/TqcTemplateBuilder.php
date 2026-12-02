<?php

namespace App\Support\Tqc;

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
 * Template XLSX impor TQC mengikuti layout export ERP Defect Analysis.
 *
 * Sheet aktif ("Data TQC") hanya berisi header + baris contoh supaya file
 * template bisa langsung dipratinjau lewat TqcImportService. Petunjuk pengisian
 * ditempatkan di sheet kedua dan tidak dibaca impor.
 */
final class TqcTemplateBuilder
{
    public const SHEET = 'Data TQC';

    /**
     * Nama kolom harus dikenali TqcCsvParser (pemetaan adaptif per nama).
     *
     * @var array<int, string>
     */
    public const HEADER = [
        'Date',
        'Time',
        'Building',
        'Cell',
        'Model',
        'Article',
        'PO',
        'Seq',
        'Destination',
        'Category',
        'Defect Name',
        'Defect',
    ];

    /**
     * Tiga defect contoh: dua pada pemeriksaan A007, satu pada A008.
     *
     * @var array<int, array<int, string>>
     */
    public const EXAMPLE_ROWS = [
        ['20261201', 'A007', 'Factory 1', 'F1-13', 'DURAMO SL2 M', 'IH8218', '0903397258', '1', 'U.S.A', 'Assembly', 'Midsole to Upper', '1'],
        ['20261201', 'A007', 'Factory 1', 'F1-13', 'DURAMO SL2 M', 'IH8218', '0903397258', '1', 'U.S.A', 'Assembly', 'Quarter/shank wrinkle', '2'],
        ['20261201', 'A008', 'Factory 1', 'F1-13', 'DURAMO SL2 M', 'IH8218', '0903397258', '1', 'U.S.A', 'Assembly', 'Over cementing', '1'],
    ];

    /**
     * Kolom yang harus dibaca sebagai teks (tanggal, jam, PO, seq).
     *
     * @var array<int, int>
     */
    private const TEXT_COLUMNS = [1, 2, 7, 8];

    /**
     * @var array<int, int>
     */
    private const WIDTHS = [12, 10, 10, 11, 20, 12, 17, 6, 14, 24, 30, 8];

    /**
     * @var array<int, array{0: string, 1: string}>
     */
    private const INSTRUCTIONS = [
        ['Sheet yang dibaca', 'Impor hanya membaca sheet aktif (sheet pertama, "Data TQC"). Sheet "Petunjuk" diabaikan.'],
        ['Baris header', 'Baris 1 berisi nama kolom. Jangan diubah; pemetaan mengikuti nama kolom, bukan urutan.'],
        ['Kolom wajib', 'Date, Cell, PO, Defect Name, Defect.'],
        ['Kolom opsional', 'Time, Building, Model, Article, Seq, Destination, Category, Qty (qty order, diabaikan).'],
        ['Format tanggal', '20261201, 2026-12-01, 01 Desember 2026, atau 01/12/2026.'],
        ['Format waktu', 'Jam (07:30) atau kode shift ERP (A007). Kode disimpan apa adanya.'],
        ['Nama pabrik', 'Isi kolom Building seperti master, mis. "Factory 1". Penulisan F1, Factory 1, dan FACTORY-1 dianggap pabrik yang sama; cell baru mengikuti ejaan master.'],
        ['Nama cell', 'Isi kolom Cell seperti master, mis. F1-13. Huruf besar/kecil dan spasi berlebih diabaikan agar tidak membuat cell ganda.'],
        ['Nomor PO', 'Alfanumerik apa adanya, mis. 0903397258 atau MTF-0046039874.'],
        ['Qty defect', 'Isi di kolom Defect. Baris dengan qty 0 dilewati; satu baris = satu defect.'],
        ['Penggabungan', 'Baris dengan Date + Time + Cell + PO + Article + Seq sama menjadi satu pemeriksaan; defect bernama sama dijumlahkan.'],
        ['Baris contoh', 'Baris 2 sampai 4 hanya contoh. Ganti dengan data asli sebelum diunggah.'],
        ['Format file', 'XLSX (template ini), XLS, atau CSV, maksimal 50 MB.'],
    ];

    public function write(string $path): void
    {
        $spreadsheet = $this->build();

        try {
            (new Xlsx($spreadsheet))->save($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @param  array<int, string>  $factories  Ejaan factory yang sudah ada di master.
     * @param  array<int, string>  $cells  Nama cell yang sudah ada di master.
     */
    public function __construct(
        private readonly array $factories = [],
        private readonly array $cells = [],
    ) {}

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
        $columns = count(self::HEADER);
        $lastColumn = Coordinate::stringFromColumnIndex($columns);
        $lastRow = count(self::EXAMPLE_ROWS) + 1;

        foreach (self::HEADER as $index => $label) {
            $sheet->setCellValueExplicit([$index + 1, 1], $label, DataType::TYPE_STRING);
        }

        foreach (self::EXAMPLE_ROWS as $rowIndex => $row) {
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

        // Pilihan dari master supaya penulisan pabrik/cell tidak bikin duplikat.
        $this->applyChoices($sheet, 'C', $this->factories);
        $this->applyChoices($sheet, 'D', $this->cells);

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

        // Excel membatasi daftar validasi 255 karakter; lewati bila terlalu panjang.
        if (mb_strlen($formula) > 250) {
            return;
        }

        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_WARNING);
        $validation->setAllowBlank(true);
        $validation->setShowErrorMessage(true);
        $validation->setErrorTitle('Nama belum ada di master');
        $validation->setError('Nilai ini akan dibuat sebagai data baru. Samakan penulisan dengan master agar tidak ganda.');
        $validation->setFormula1($formula);

        $sheet->setDataValidation($column.'2:'.$column.'1000', $validation);
    }

    private function fillInstructions(Worksheet $sheet): void
    {
        $sheet->setTitle('Petunjuk');
        $sheet->setCellValue('A1', 'Petunjuk template impor TQC');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->setCellValue('A3', 'Bagian');
        $sheet->setCellValue('B3', 'Keterangan');
        $sheet->getStyle('A3:B3')->getFont()->setBold(true);
        $sheet->getStyle('A3:B3')->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE5E7EB');

        $row = 4;

        $instructions = self::INSTRUCTIONS;

        if ($this->factories !== [] || $this->cells !== []) {
            $instructions[] = ['Daftar pilihan', 'Kolom Building dan Cell punya daftar pilihan dari master saat file dibuka di Excel. Nilai baru tetap boleh diketik, tetapi penulisan yang berbeda akan membuat data baru.'];
        }

        foreach ($instructions as [$label, $description]) {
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
