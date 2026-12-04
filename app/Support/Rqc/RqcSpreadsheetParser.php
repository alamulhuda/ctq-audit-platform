<?php

namespace App\Support\Rqc;

use App\Models\RqcInspection;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Pembaca file XLSX/XLS/CSV untuk impor RQC.
 *
 * Pemetaan kolom adaptif berbasis nama header, kompatibel dengan template
 * impor RQC maupun file hasil Ekspor XLSX/CSV RQC (kolom foto & kolom
 * kalkulasi otomatis diabaikan).
 */
final class RqcSpreadsheetParser
{
    /**
     * @var array<int, string>
     */
    public const REQUIRED_FIELDS = [
        'inspected_date',
        'checking_time',
        'cell',
        'model',
        'po_number',
        'roving',
        'process',
    ];

    /**
     * @var array<int, string>
     */
    public const IGNORED_FIELDS = [
        'created_by',
        'total_defect',
        'sample_size',
        'defect_rate',
        'pass_rate',
        'ctq_type',
        'qty_check',
        'item_qty_defect',
        'photo',
        'photo_action_plan',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    private const HEADER_ALIASES = [
        'inspected_date' => ['tanggal', 'date', 'inspected date', 'tgl'],
        'checking_time' => ['checking time', 'waktu', 'sesi', 'waktu pengecekan'],
        'cell' => ['cell', 'line'],
        'model' => ['model', 'nama model'],
        'area' => ['area'],
        'po_number' => ['po', 'no po', 'po number', 'nomor po'],
        'article' => ['article', 'artikel'],
        'qty_order' => ['qty order', 'order qty'],
        'roving' => ['roving', 'nik roving', 'nama roving', 'inspector'],
        'note' => ['catatan', 'note', 'notes', 'keterangan'],
        'process' => ['proses', 'process', 'nama proses'],
        'defect_name' => ['nama defect', 'defect name', 'defect'],
        'defect_qty' => ['qty per defect', 'qty defect', 'defect qty', 'qty'],
        'root_cause' => ['root cause', 'akar masalah'],
        'action_plan' => ['action plan', 'rencana aksi', 'immediate action'],
        'stop_line_duration' => ['durasi stop line', 'stop line', 'stop line duration'],
        'corrective' => ['corrective', 'corrective action', 'tindakan perbaikan'],
        // Kolom dari file Ekspor yang otomatis diabaikan saat impor
        'created_by' => ['diinput oleh', 'created by'],
        'total_defect' => ['total defect'],
        'sample_size' => ['sampel pcs', 'sampel', 'sample size'],
        'defect_rate' => ['defect rate'],
        'pass_rate' => ['pass rate'],
        'ctq_type' => ['tipe ctq', 'ctq type'],
        'qty_check' => ['qty check'],
        'photo' => ['foto defect', 'photo defect', 'photo'],
        'photo_action_plan' => ['foto action plan', 'photo action plan'],
    ];

    /**
     * @var array<string, int>
     */
    private const INDONESIAN_MONTHS = [
        'januari' => 1, 'jan' => 1, 'january' => 1,
        'februari' => 2, 'feb' => 2, 'february' => 2,
        'maret' => 3, 'mar' => 3, 'march' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'jun' => 6, 'june' => 6,
        'juli' => 7, 'jul' => 7, 'july' => 7,
        'agustus' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8, 'august' => 8,
        'september' => 9, 'sep' => 9, 'sept' => 9,
        'oktober' => 10, 'okt' => 10, 'oct' => 10, 'october' => 10,
        'november' => 11, 'nov' => 11,
        'desember' => 12, 'des' => 12, 'dec' => 12, 'december' => 12,
    ];

    /**
     * @return array{
     *     header: array<int, string>,
     *     mapping: array<string, int>,
     *     rows: array<int, array{row_number: int, data: array<string, string>}>,
     * }
     */
    public function parse(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RqcParseException('File tidak bisa dibaca.');
        }

        $rawRows = $this->readRows($path);

        if ($rawRows === []) {
            throw new RqcParseException('File kosong atau tidak berisi data.');
        }

        $headerRow = null;
        $headerRowIndex = null;

        foreach ($rawRows as $index => $cells) {
            if ($this->isRowEmpty($cells)) {
                continue;
            }

            $headerRow = array_map(fn (string $v): string => trim($v), $cells);
            $headerRowIndex = $index;
            break;
        }

        if ($headerRow === null || $headerRowIndex === null) {
            throw new RqcParseException('File tidak berisi header kolom.');
        }

        $mapping = $this->mapHeader($headerRow);

        $missing = array_values(array_diff(self::REQUIRED_FIELDS, array_keys($mapping)));

        if ($missing !== []) {
            $labels = array_map(fn (string $field): string => $this->fieldLabel($field), $missing);

            throw new RqcParseException(
                'Header kolom wajib belum lengkap: '.implode(', ', $labels).'. Gunakan template XLSX RQC.',
            );
        }

        $rows = [];
        $count = count($rawRows);

        for ($i = $headerRowIndex + 1; $i < $count; $i++) {
            $cells = $rawRows[$i];

            if ($this->isRowEmpty($cells)) {
                continue;
            }

            $data = [];

            foreach ($mapping as $field => $colIndex) {
                $data[$field] = trim((string) ($cells[$colIndex] ?? ''));
            }

            $rows[] = [
                'row_number' => $i + 1,
                'data' => $data,
            ];
        }

        return [
            'header' => $headerRow,
            'mapping' => $mapping,
            'rows' => $rows,
        ];
    }

    public function parseDate(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        // Serial tanggal Excel (angka 5 digit atau desimal)
        if (is_numeric($value) && ! preg_match('/^\d{8}$/', $value)) {
            $num = (float) $value;

            if ($num >= 20000 && $num <= 100000) {
                try {
                    return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject($num))->toDateString();
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
            return $this->validDate((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', $value, $m)) {
            return $this->validDate((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $value, $m)) {
            return $this->validDate((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        // Format bulan Indonesia/Inggris: "01 Desember 2026"
        if (preg_match('/^(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})$/u', $value, $m)) {
            $month = self::INDONESIAN_MONTHS[mb_strtolower($m[2])] ?? null;

            if ($month !== null) {
                return $this->validDate((int) $m[3], $month, (int) $m[1]);
            }
        }

        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    public function parseCheckingTime(string $value): ?string
    {
        $normalized = mb_strtolower(trim($value));

        return match ($normalized) {
            'pagi', 'morning' => RqcInspection::MORNING,
            'sore', 'afternoon' => RqcInspection::AFTERNOON,
            default => null,
        };
    }

    public function parseNonNegativeInt(string $value): ?int
    {
        $value = trim($value);

        if ($value === '') {
            return 0;
        }

        if (! preg_match('/^-?\d+(?:\.0+)?$/', $value)) {
            return null;
        }

        $int = (int) round((float) $value);

        return $int >= 0 ? $int : null;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readRows(string $path): array
    {
        if ($this->isSpreadsheetBinary($path)) {
            return $this->readSpreadsheet($path);
        }

        return $this->readCsv($path);
    }

    private function isSpreadsheetBinary(string $path): bool
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $magic = fread($handle, 8);
        fclose($handle);

        if ($magic === false) {
            return false;
        }

        // ZIP (XLSX) atau OLE2 (XLS)
        return str_starts_with($magic, "PK\x03\x04")
            || str_starts_with($magic, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readSpreadsheet(string $path): array
    {
        try {
            $spreadsheet = IOFactory::load($path);
        } catch (\Throwable $exception) {
            throw new RqcParseException(
                'File spreadsheet tidak bisa dibaca: '.$exception->getMessage(),
                previous: $exception,
            );
        }

        $sheet = $spreadsheet->getActiveSheet();
        $lastRow = $sheet->getHighestDataRow();
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $rows = [];

        try {
            for ($row = 1; $row <= $lastRow; $row++) {
                $cells = [];

                for ($column = 1; $column <= $lastColumn; $column++) {
                    $cell = $sheet->getCell([$column, $row]);
                    $cells[] = $this->stringify($cell->getValue(), $cell->getFormattedValue());
                }

                $rows[] = $cells;
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RqcParseException('File CSV tidak bisa dibuka.');
        }

        $firstLine = fgets($handle);
        rewind($handle);

        if ($firstLine === false) {
            fclose($handle);

            return [];
        }

        $cleanFirst = ltrim($firstLine, "\xEF\xBB\xBF");
        $delimiter = substr_count($cleanFirst, ';') > substr_count($cleanFirst, ',') ? ';' : ',';
        $rows = [];
        $lineIndex = 0;

        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($lineIndex === 0 && isset($cells[0])) {
                $cells[0] = ltrim((string) $cells[0], "\xEF\xBB\xBF");
            }

            $rows[] = array_map(fn (?string $v): string => (string) $v, $cells);
            $lineIndex++;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<int, string>  $headerRow
     * @return array<string, int>
     */
    private function mapHeader(array $headerRow): array
    {
        $normalizedHeaders = array_map(
            fn (string $label): string => $this->normalizeHeader($label),
            $headerRow,
        );

        $mapping = [];
        $hasQtyPerDefect = false;

        foreach ($normalizedHeaders as $index => $normalized) {
            if ($normalized === 'qty per defect') {
                $hasQtyPerDefect = true;
                $mapping['defect_qty'] = $index;
                break;
            }
        }

        foreach ($normalizedHeaders as $index => $normalized) {
            if ($normalized === '') {
                continue;
            }

            if ($hasQtyPerDefect && $normalized === 'qty defect') {
                $mapping['item_qty_defect'] = $index;

                continue;
            }

            foreach (self::HEADER_ALIASES as $field => $aliases) {
                if (array_key_exists($field, $mapping)) {
                    continue;
                }

                if (in_array($normalized, $aliases, true)) {
                    $mapping[$field] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }

    private function normalizeHeader(string $label): string
    {
        $clean = mb_strtolower(trim($label));
        $clean = preg_replace('/[^a-z0-9]+/u', ' ', $clean) ?? $clean;

        return trim($clean);
    }

    private function fieldLabel(string $field): string
    {
        return match ($field) {
            'inspected_date' => 'Tanggal',
            'checking_time' => 'Checking Time',
            'cell' => 'Cell',
            'model' => 'Model',
            'po_number' => 'PO',
            'roving' => 'Roving',
            'process' => 'Proses',
            default => $field,
        };
    }

    /**
     * @param  array<int, string>  $cells
     */
    private function isRowEmpty(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function stringify(mixed $value, string $formatted): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            default => $formatted,
        };
    }

    private function validDate(int $year, int $month, int $day): ?string
    {
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
