<?php

namespace App\Support\Tqc;

use Carbon\CarbonImmutable;

/**
 * Pembaca CSV TQC dari ERP.
 *
 * File ERP punya 16 kolom. Bila baris pertama dikenali sebagai header, kolom
 * dipetakan lewat nama (adaptif). Bila tidak, dipakai urutan tetap sesuai
 * docs/decisions/0001: kolom 14 = defect_code, 15 = qty defect, 16 = qty_check
 * (kolom terakhir diabaikan untuk penyebut).
 */
final class TqcCsvParser
{
    /**
     * Urutan kolom file ERP lama (tanpa header). Kolom ke-8 dulu berisi tipe
     * CTQ; TQC tidak memakai tipe, jadi kolom itu dibaca lalu diabaikan.
     *
     * @var array<int, string|null>
     */
    public const POSITIONAL = [
        0 => 'date',
        1 => 'time_start',
        2 => 'time_end',
        3 => 'cell',
        4 => 'po_number',
        5 => 'seq',
        6 => 'category',
        7 => null,
        8 => 'defect_name',
        9 => 'pwi_no',
        10 => 'article',
        11 => 'destination',
        12 => 'model',
        13 => 'defect_code',
        14 => 'qty',
        15 => 'qty_check',
    ];

    /**
     * @var array<int, string>
     */
    public const REQUIRED = ['date', 'cell', 'po_number', 'defect_name', 'qty'];

    /**
     * @var array<string, array<int, string>>
     */
    private const ALIASES = [
        'date' => ['tanggal', 'tgl', 'date', 'inspectiondate', 'tglinspeksi', 'tanggalinspeksi', 'tqcdate', 'productiondate', 'tglproduksi'],
        'time_start' => ['jammulai', 'jamawal', 'waktumulai', 'mulai', 'timestart', 'starttime', 'start', 'jam', 'jaminspeksi', 'timein', 'time'],
        'time_end' => ['jamakhir', 'jamselesai', 'waktuselesai', 'selesai', 'timeend', 'endtime', 'end', 'timeout'],
        'cell' => ['cell', 'cells', 'line', 'sel', 'cellline', 'cellname', 'namacell'],
        'po_number' => ['po', 'nopo', 'nomorpo', 'ponumber', 'purchaseorder', 'poorder', 'orderno', 'ordernumber', 'order', 'orderid'],
        'pwi_no' => ['pwi', 'nopwi', 'pwino', 'pwinumber', 'pwiji'],
        'seq' => ['seq', 'sequence', 'nourut', 'urut', 'urutan', 'seqno', 'seqnumber', 'nomorurut'],
        'category' => ['category', 'kategori', 'katagori'],
        'defect_name' => ['defectname', 'namadefect', 'defectdesc', 'jenisdefect', 'deskripsidefect', 'defectdescription', 'namacacat', 'cacat'],
        'defect_code' => ['defectcode', 'kodedefect', 'kode', 'code', 'kd', 'kddefect', 'defcode', 'part', 'partno', 'partnumber'],
        'qty' => ['qty', 'qtydefect', 'jumlah', 'jumlahdefect', 'defectqty', 'defectquantity', 'quantity', 'qtyng', 'jumlahng', 'totaldefect', 'qtycacat', 'defect'],
        'qty_check' => ['qtycheck', 'qtycek', 'checkqty', 'quantitycheck', 'qtyperiksa', 'samplecheck', 'qtyorder', 'orderqty', 'quantityorder'],
        'article' => ['article', 'art', 'artikel', 'articleart'],
        'destination' => ['destination', 'tujuan', 'negara', 'country'],
        'model' => ['model', 'modelname', 'namamodel', 'articlemodel', 'style', 'stylename'],
        'factory' => ['factory', 'pabrik', 'plant', 'building', 'gedung'],
    ];

    /**
     * Urutan pencocokan `contains`. Field yang lebih spesifik didahulukan
     * supaya "qty check" tidak dianggap "qty" dan "defect code" bukan "defect".
     *
     * @var array<int, string>
     */
    private const CONTAINS_ORDER = [
        'qty_check',
        'time_start',
        'time_end',
        'defect_code',
        'defect_name',
        'po_number',
        'pwi_no',
        'qty',
        'date',
        'cell',
        'seq',
        'category',
        'article',
        'destination',
        'model',
        'factory',
    ];

    /**
     * @var array<string, int>
     */
    private const MONTHS = [
        'januari' => 1, 'january' => 1, 'jan' => 1,
        'februari' => 2, 'february' => 2, 'feb' => 2, 'pebruari' => 2,
        'maret' => 3, 'march' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'june' => 6, 'jun' => 6,
        'juli' => 7, 'july' => 7, 'jul' => 7,
        'agustus' => 8, 'august' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9,
        'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nopember' => 11, 'nov' => 11,
        'desember' => 12, 'december' => 12, 'des' => 12, 'dec' => 12,
    ];

    public function parse(string $path): TqcParseResult
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new TqcParseException('File CSV tidak bisa dibaca.');
        }

        $delimiter = $this->detectDelimiter($path);

        try {
            return $this->parseRows(
                (function () use ($handle, $delimiter): \Generator {
                    while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                        yield $cells;
                    }
                })(),
                $delimiter,
            );
        } finally {
            fclose($handle);
        }
    }

    /**
     * Baris sudah tersedia (mis. dari XLSX) tanpa melewati pembacaan CSV.
     *
     * @param  iterable<int, array<int, mixed>>  $inputRows
     */
    public function parseRows(iterable $inputRows, string $delimiter = ','): TqcParseResult
    {
        $header = null;
        $mapping = [];
        $rows = [];
        $failures = [];
        $rowsRead = 0;
        $rowsSkipped = 0;
        $line = 0;

        foreach ($inputRows as $cells) {
            $line++;

            if ($cells === [null]) {
                continue;
            }

            $cells = array_map(fn (mixed $value): string => $this->clean($value), $cells);

            if ($line === 1) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cells[0]) ?? $cells[0];
            }

            if ($this->isBlank($cells)) {
                continue;
            }

            if ($header === null) {
                if ($this->looksLikeHeader($cells)) {
                    $header = $cells;
                    $mapping = $this->mappingFromHeader($cells);
                    $this->assertRequiredMapped($mapping);

                    continue;
                }

                $header = [];
                $mapping = array_flip(array_filter(self::POSITIONAL, fn (?string $field): bool => $field !== null));
            }

            $rowsRead++;
            $row = $this->mapRow($mapping, $cells);
            $normalized = $this->normalizeRow($row);

            if (is_string($normalized)) {
                $failures[] = ['row' => $line, 'reason' => $normalized];

                continue;
            }

            if ($normalized === null) {
                $rowsSkipped++;

                continue;
            }

            $rows[] = $normalized + ['row' => $line];
        }

        if ($header === null) {
            throw new TqcParseException('File CSV kosong atau tidak berisi baris data.');
        }

        return new TqcParseResult(
            rows: $rows,
            failures: $failures,
            rowsRead: $rowsRead,
            rowsSkipped: $rowsSkipped,
            header: $header,
            mapping: $mapping,
            delimiter: $delimiter,
        );
    }

    private function detectDelimiter(string $path): string
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return ',';
        }

        $firstLine = (string) fgets($handle);
        fclose($handle);

        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;

        $best = ',';
        $bestCount = 0;

        foreach ([',', ';', "\t", '|'] as $candidate) {
            $count = substr_count($firstLine, $candidate);

            if ($count > $bestCount) {
                $best = $candidate;
                $bestCount = $count;
            }
        }

        return $best;
    }

    /**
     * @param  array<int, string>  $cells
     */
    private function isBlank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $cells
     */
    private function looksLikeHeader(array $cells): bool
    {
        $matches = 0;

        foreach ($cells as $cell) {
            if ($this->fieldForHeader($cell) !== null) {
                $matches++;
            }
        }

        return $matches >= 2 && $this->parseDate($cells[0] ?? '') === null;
    }

    /**
     * @param  array<int, string>  $cells
     * @return array<string, int>
     */
    private function mappingFromHeader(array $cells): array
    {
        $mapping = [];
        $defectQtyIndex = null;
        $genericQtyIndex = null;

        foreach ($cells as $index => $cell) {
            $key = $this->normalizeKey($cell);

            if (in_array($key, ['defect', 'defectqty', 'defectquantity', 'qtydefect'], true)) {
                $defectQtyIndex ??= $index;
            }

            if ($key === 'qty') {
                $genericQtyIndex ??= $index;
            }
        }

        // ERP memakai "Qty" untuk qty order dan "Defect" untuk qty defect.
        // Bila keduanya ada, kolom defect yang menjadi qty dan "Qty" diabaikan
        // seperti qty_check.
        if ($defectQtyIndex !== null) {
            $mapping['qty'] = $defectQtyIndex;

            if ($genericQtyIndex !== null) {
                $mapping['qty_check'] = $genericQtyIndex;
            }
        }

        foreach ($cells as $index => $cell) {
            $field = $this->fieldForHeader($cell);

            if ($field === null || isset($mapping[$field])) {
                continue;
            }

            if ($defectQtyIndex !== null && ($field === 'qty' || $field === 'qty_check')) {
                continue;
            }

            $mapping[$field] = $index;
        }

        return $mapping;
    }

    /**
     * @param  array<string, int>  $mapping
     */
    private function assertRequiredMapped(array $mapping): void
    {
        $missing = array_values(array_diff(self::REQUIRED, array_keys($mapping)));

        if ($missing !== []) {
            throw new TqcParseException(
                'Kolom wajib tidak ditemukan di header: '.implode(', ', $missing).
                '. Periksa nama kolom atau gunakan file tanpa header 16 kolom.'
            );
        }
    }

    private function fieldForHeader(string $value): ?string
    {
        $normalized = $this->normalizeKey($value);

        if ($normalized === '') {
            return null;
        }

        foreach (self::ALIASES as $field => $aliases) {
            if (in_array($normalized, $aliases, true)) {
                return $field;
            }
        }

        foreach (self::CONTAINS_ORDER as $field) {
            foreach (self::ALIASES[$field] as $alias) {
                if (strlen($alias) >= 4 && str_contains($normalized, $alias)) {
                    return $field;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $mapping
     * @param  array<int, string>  $cells
     * @return array<string, string>
     */
    private function mapRow(array $mapping, array $cells): array
    {
        $row = [];

        foreach ($mapping as $field => $index) {
            $row[$field] = $cells[$index] ?? '';
        }

        return $row;
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>|string|null null = baris diabaikan
     */
    private function normalizeRow(array $row): array|string|null
    {
        $date = $this->parseDate($row['date'] ?? '');

        if ($date === null) {
            return 'Tanggal tidak dikenali: "'.($row['date'] ?? '').'"';
        }

        $cell = $this->parseText($row['cell'] ?? '');

        if ($cell === null) {
            return 'Cell kosong';
        }

        $po = $this->parsePo($row['po_number'] ?? '');

        if ($po === null) {
            return 'Nomor PO kosong';
        }

        $defect = $this->parseText($row['defect_name'] ?? '');

        if ($defect === null) {
            return 'Nama defect kosong';
        }

        $qty = $this->parseQty($row['qty'] ?? '');

        if ($qty === null) {
            return 'Qty defect tidak dikenali: "'.($row['qty'] ?? '').'"';
        }

        if ($qty === 0) {
            return null;
        }

        $timeStart = $this->parseTime($row['time_start'] ?? '') ?? $this->timeFromDate($row['date'] ?? '');
        $timeCode = mb_strtoupper((string) $this->parseText($row['time_start'] ?? ''));

        if ($timeStart === null && $this->looksLikeTimeCode($timeCode)) {
            $timeStart = $timeCode;
        }

        return [
            'date' => $date,
            'time_start' => $timeStart ?? '00:00:00',
            'cell' => $cell,
            'factory' => $this->parseText($row['factory'] ?? ''),
            'po_number' => $po,
            'pwi_no' => $this->parseText($row['pwi_no'] ?? ''),
            'article' => $this->parseText($row['article'] ?? ''),
            'destination' => $this->parseText($row['destination'] ?? ''),
            'model' => $this->parseText($row['model'] ?? ''),
            'seq' => $this->parseInt($row['seq'] ?? '') ?? 0,
            'category' => $this->parseText($row['category'] ?? ''),
            'defect_name' => $defect,
            'defect_code' => $this->parseText($row['defect_code'] ?? ''),
            'qty' => $qty,
        ];
    }

    private function clean(mixed $value): string
    {
        $value = (string) $value;

        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        $value = str_replace(["\u{00A0}", "\u{200B}"], ' ', $value);

        return trim($value);
    }

    private function normalizeKey(string $value): string
    {
        $value = strtolower($this->clean($value));

        return preg_replace('/[^a-z0-9]+/', '', $value) ?? '';
    }

    private function parseText(string $value): ?string
    {
        $value = preg_replace('/\s+/u', ' ', $this->clean($value)) ?? '';

        return $value === '' ? null : $value;
    }

    private function parseDate(string $value): ?string
    {
        $value = $this->clean($value);

        if ($value === '') {
            return null;
        }

        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) (float) $value)->toDateString();
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            return $this->buildDate((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
            return $this->buildDate((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})/', $value, $m)) {
            return $this->buildDate($this->fullYear((int) $m[3]), (int) $m[2], (int) $m[1]);
        }

        if (preg_match('/^(\d{1,2})[\s\-]+([A-Za-z]+)[\s\-,]+(\d{2,4})/u', $value, $m)) {
            $month = $this->monthNumber($m[2]);

            if ($month !== null) {
                return $this->buildDate($this->fullYear((int) $m[3]), $month, (int) $m[1]);
            }
        }

        return null;
    }

    private function parseTime(string $value): ?string
    {
        $value = $this->clean($value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/(\d{1,2})[:.](\d{2})(?:[:.](\d{2}))?/', $value, $m)) {
            $hour = $this->applyMeridiem((int) $m[1], $value);

            return $this->buildTime($hour, (int) $m[2], isset($m[3]) ? (int) $m[3] : 0);
        }

        if (preg_match('/^(\d{1,2})\s*([AP])\.?M\.?$/i', $value, $m)) {
            $hour = (int) $m[1] % 12;

            if (strtoupper($m[2]) === 'P') {
                $hour += 12;
            }

            return $this->buildTime($hour, 0, 0);
        }

        if (is_numeric($value)) {
            $number = (float) $value;

            if ($number >= 0 && $number < 1) {
                $minutes = (int) round($number * 24 * 60);

                return $this->buildTime(intdiv($minutes, 60), $minutes % 60, 0);
            }

            $digits = (int) $number;

            if ($digits >= 0 && $digits <= 2359) {
                return $this->buildTime(intdiv($digits, 100), $digits % 100, 0);
            }
        }

        return null;
    }

    private function parseQty(string $value): ?int
    {
        $value = $this->clean($value);

        if ($value === '') {
            return null;
        }

        $value = preg_replace('/[^\d.,\-]/', '', $value) ?? '';

        if ($value === '' || $value === '-') {
            return null;
        }

        $lastDot = strrpos($value, '.');
        $lastComma = strrpos($value, ',');

        if ($lastDot !== false && $lastComma !== false) {
            $decimal = $lastDot > $lastComma ? '.' : ',';
            $value = str_replace($decimal === '.' ? ',' : '.', '', $value);
            $value = str_replace($decimal, '.', $value);
        } elseif ($lastDot !== false || $lastComma !== false) {
            $separator = $lastDot !== false ? '.' : ',';
            $after = substr($value, strrpos($value, $separator) + 1);

            if (strlen($after) === 3 && substr_count($value, $separator) >= 1 && strlen($value) > 4) {
                $value = str_replace($separator, '', $value);
            } else {
                $value = str_replace($separator, '.', $value);
            }
        }

        if (! is_numeric($value)) {
            return null;
        }

        $number = (int) round((float) $value);

        return $number >= 0 ? $number : null;
    }

    private function applyMeridiem(int $hour, string $value): int
    {
        if (! preg_match('/\b([AP])\.?M\.?\b/i', $value, $m)) {
            return $hour;
        }

        $hour %= 12;

        return strtoupper($m[1]) === 'P' ? $hour + 12 : $hour;
    }

    private function parseInt(string $value): ?int
    {
        $value = $this->clean($value);

        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        $number = (int) round((float) $value);

        return $number >= 0 ? $number : null;
    }

    private function parsePo(string $value): ?string
    {
        $value = preg_replace('/\s+/u', '', $this->clean($value)) ?? '';

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d+)(\.0+)?$/', $value, $m)) {
            $digits = ltrim($m[1], '0');

            return $digits === '' ? '0' : $digits;
        }

        if (preg_match('/^\d+(?:\.\d+)?E\+\d+$/i', $value)) {
            return sprintf('%.0f', (float) $value);
        }

        return strtoupper($value);
    }

    private function buildDate(int $year, int $month, int $day): ?string
    {
        if ($year < 100) {
            $year = $this->fullYear($year);
        }

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private function buildTime(int $hour, int $minute, int $second): ?string
    {
        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59 || $second < 0 || $second > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
    }

    private function fullYear(int $year): int
    {
        if ($year < 100) {
            return 2000 + $year;
        }

        return $year;
    }

    private function monthNumber(string $name): ?int
    {
        $key = strtolower($this->clean($name));

        return self::MONTHS[$key] ?? null;
    }

    /**
     * Sebagian ekspor menaruh jam di kolom tanggal.
     */
    private function timeFromDate(string $value): ?string
    {
        if (preg_match('/\d{4}-\d{2}-\d{2}[ T](\d{1,2}):(\d{2})(?::(\d{2}))?/', $value, $m)) {
            return $this->buildTime((int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : 0);
        }

        return null;
    }

    /**
     * ERP kadang memakai kode shift (mis. A007) di kolom Time. Kode itu
     * disimpan apa adanya supaya baris dari shift berbeda tidak tergabung.
     */
    private function looksLikeTimeCode(string $value): bool
    {
        return $value !== ''
            && mb_strlen($value) <= 8
            && preg_match('/^[A-Z0-9][A-Z0-9._\/-]*$/u', $value) === 1;
    }
}
