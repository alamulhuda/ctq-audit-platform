<?php

namespace App\Support\Tqc;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Membaca sheet aktif export ERP (XLSX/XLS) menjadi baris teks.
 *
 * Nilai dibaca apa adanya supaya serial tanggal dan kode seperti A007 tetap
 * bisa dinormalisasi oleh TqcCsvParser.
 */
final class TqcSpreadsheetReader
{
    /**
     * @return \Generator<int, array<int, string>>
     */
    public function rows(string $path): \Generator
    {
        try {
            $spreadsheet = IOFactory::load($path);
        } catch (\Throwable $exception) {
            throw new TqcParseException(
                'File spreadsheet tidak bisa dibaca: '.$exception->getMessage(),
                previous: $exception,
            );
        }

        $sheet = $spreadsheet->getActiveSheet();
        $lastRow = $sheet->getHighestDataRow();
        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        try {
            for ($row = 1; $row <= $lastRow; $row++) {
                $cells = [];

                for ($column = 1; $column <= $lastColumn; $column++) {
                    $cell = $sheet->getCell([$column, $row]);
                    $cells[] = $this->stringify($cell->getValue(), $cell->getFormattedValue());
                }

                yield $cells;
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }
    }

    private function stringify(mixed $value, string $formatted): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            default => $formatted,
        };
    }
}
