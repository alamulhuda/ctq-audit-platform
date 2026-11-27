<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Bucket tanggal bersama untuk dashboard RQC dan TQC.
 *
 * Defect dan sampel selalu dijumlahkan per bucket lebih dulu; persentase
 * tidak pernah dirata-ratakan dari persentase harian.
 */
final class DashboardPeriods
{
    public const MONTHS_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    public static function expression(string $period, string $column): string
    {
        return match ($period) {
            DashboardFilters::WEEKLY => "DATE_SUB({$column}, INTERVAL WEEKDAY({$column}) DAY)",
            DashboardFilters::MONTHLY => "DATE_FORMAT({$column}, '%Y-%m-01')",
            default => $column,
        };
    }

    /**
     * @return array<int, array{key: string, label: string, year: string, start: string, end: string}>
     */
    public static function keys(DashboardFilters $filters, string $period): array
    {
        $buckets = [];

        if ($period === DashboardFilters::DAILY) {
            for ($date = $filters->dateFrom; $date->lessThanOrEqualTo($filters->dateTo); $date = $date->addDay()) {
                $buckets[] = [
                    'key' => $date->toDateString(),
                    'label' => self::dailyLabel($date),
                    'year' => $date->format('Y'),
                    'start' => $date->toDateString(),
                    'end' => $date->toDateString(),
                ];
            }

            return $buckets;
        }

        if ($period === DashboardFilters::WEEKLY) {
            $start = $filters->dateFrom->startOfWeek(CarbonImmutable::MONDAY);

            for ($week = $start; $week->lessThanOrEqualTo($filters->dateTo); $week = $week->addWeek()) {
                $buckets[] = [
                    'key' => $week->toDateString(),
                    'label' => 'Minggu '.self::dailyLabel($week),
                    'year' => $week->format('Y'),
                    'start' => $week->toDateString(),
                    'end' => $week->addDays(4)->toDateString(),
                ];
            }

            return $buckets;
        }

        for ($month = $filters->dateFrom->startOfMonth(); $month->lessThanOrEqualTo($filters->dateTo); $month = $month->addMonth()) {
            $buckets[] = [
                'key' => $month->toDateString(),
                'label' => self::MONTHS_SHORT[(int) $month->month].' '.$month->year,
                'year' => $month->format('Y'),
                'start' => $month->toDateString(),
                'end' => $month->endOfMonth()->toDateString(),
            ];
        }

        return $buckets;
    }

    public static function dailyLabel(CarbonImmutable $date): string
    {
        return sprintf('%02d %s', $date->day, self::MONTHS_SHORT[(int) $date->month]);
    }
}
