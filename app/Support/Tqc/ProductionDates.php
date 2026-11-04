<?php

namespace App\Support\Tqc;

use Carbon\CarbonImmutable;

/**
 * Kandidat tanggal produksi untuk satu periode.
 *
 * Dipakai aksi "Tambah periode" agar admin tidak mengetik tanggal satu per
 * satu, tetapi tetap bisa membuang hari jeda sebelum disimpan.
 */
final class ProductionDates
{
    /**
     * @param  array<int, int>  $weekdays  ISO 1 (Senin) sampai 7 (Minggu)
     * @return array<int, string>
     */
    public static function between(string $from, string $to, array $weekdays): array
    {
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->startOfDay();

        if ($end->lessThan($start)) {
            return [];
        }

        $workDays = array_map('intval', $weekdays === [] ? [1, 2, 3, 4, 5] : $weekdays);

        $dates = [];

        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            if (in_array($date->dayOfWeekIso, $workDays, true)) {
                $dates[] = $date->toDateString();
            }
        }

        return $dates;
    }

    /**
     * Baris siap pakai untuk repeater: tanggal + jam kerja bawaan.
     *
     * @param  array<int, int>  $weekdays
     * @return array<int, array{date: string, hours: int}>
     */
    public static function rows(string $from, string $to, array $weekdays, int $hours): array
    {
        $hours = max(1, min(24, $hours));

        return array_map(
            fn (string $date): array => ['date' => $date, 'hours' => $hours],
            self::between($from, $to, $weekdays),
        );
    }
}
