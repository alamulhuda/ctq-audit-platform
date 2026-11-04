<?php

namespace App\Support\Tqc;

/**
 * Hasil pembacaan satu file CSV TQC.
 *
 * `rows` hanya berisi baris valid yang masih perlu diresolusi ke master
 * (cell, PO, model). `failures` menyimpan baris yang gagal dinormalkan.
 */
final class TqcParseResult
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, array{row: int, reason: string}>  $failures
     * @param  array<int, string>  $header
     * @param  array<string, int>  $mapping
     */
    public function __construct(
        public readonly array $rows,
        public readonly array $failures,
        public readonly int $rowsRead,
        public readonly int $rowsSkipped,
        public readonly array $header,
        public readonly array $mapping,
        public readonly string $delimiter,
    ) {}

    public function hasHeader(): bool
    {
        return $this->header !== [];
    }
}
