<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsesDashboardFilters;
use App\Models\DashboardSetting;
use App\Services\RqcDashboardService;
use App\Support\DashboardFilters;
use Carbon\CarbonImmutable;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Collection;

/**
 * Ringkasan operasional untuk admin.
 *
 * Angka mengikuti filter dashboard (rentang tanggal, model, area, cell, PO).
 * Sampel RQC = sesi x 20; TQC memakai penyebut dari kalender produksi, bukan
 * qty check file, dan persentase tidak dirata-ratakan.
 */
class TodayOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;
    use UsesDashboardFilters;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Ringkasan';

    public function getDescription(): string
    {
        return $this->dashboardFilters()->rangeLabel().' · filter dashboard';
    }

    protected function getStats(): array
    {
        $filters = $this->dashboardFilters();
        $summary = app(RqcDashboardService::class)->summary($filters);
        $dashboard = DashboardSetting::current();
        $dailyThreshold = max(0.0, (float) $dashboard->daily_defect_threshold) / 100;

        $rqcDefect = (int) $summary['defect'];
        $rqcSample = (int) $summary['sample'];
        $rqcRate = $summary['defect_rate'];

        $tqcDefect = (int) $this->tqcDefectQuery($filters)->sum('tqc_defects.qty');
        $tqcSample = (int) $this->tqcSampleQuery($filters)->sum('qty_check');
        $tqcRate = $tqcSample > 0 ? $tqcDefect / $tqcSample : null;

        $today = CarbonImmutable::today();
        $monthStart = $today->startOfMonth();
        $recordedDays = $this->tqcSampleQuery($filters, $monthStart, $today)
            ->distinct()
            ->count('check_date');
        $workDays = $this->workDaysSoFar($monthStart, $today, $dashboard->week_days);
        $coverage = $workDays > 0 ? $recordedDays / $workDays : null;
        $trend = $this->sevenDayTrend($filters);

        return [
            Stat::make('Sesi RQC', (string) $summary['sessions'])
                ->description($summary['areas'].' area · '.$summary['models'].' model')
                ->descriptionIcon('heroicon-m-clipboard-document-check')
                ->chart($trend['sessions'])
                ->color($summary['sessions'] > 0 ? 'success' : 'gray'),
            Stat::make('Defect rate RQC', $this->percent($rqcRate))
                ->description($rqcDefect.' defect / '.$rqcSample.' sampel')
                ->descriptionIcon('heroicon-m-calculator')
                ->chart($trend['rqc_rate'])
                ->color($this->thresholdColor($rqcRate, $dailyThreshold)),
            Stat::make('Defect rate TQC', $this->percent($tqcRate))
                ->description($tqcSample > 0 ? $tqcDefect.' defect / '.$tqcSample.' cek' : 'Belum ada kalender')
                ->descriptionIcon('heroicon-m-beaker')
                ->chart($trend['tqc_rate'])
                ->color($tqcSample > 0 ? $this->thresholdColor($tqcRate, $dailyThreshold) : 'gray'),
            Stat::make('Cakupan kalender TQC', $this->percent($coverage))
                ->description($recordedDays.' / '.$workDays.' hari kerja bulan ini')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->chart($trend['tqc_rows'])
                ->color(match (true) {
                    $coverage === null => 'gray',
                    $coverage >= 0.9 => 'success',
                    $coverage >= 0.5 => 'warning',
                    default => 'danger',
                }),
        ];
    }

    private function percent(?float $rate): string
    {
        return $rate === null ? '—' : number_format($rate * 100, 1, ',', '.').'%';
    }

    private function thresholdColor(?float $rate, float $threshold): string
    {
        if ($rate === null) {
            return 'gray';
        }

        return $rate > $threshold ? 'danger' : 'success';
    }

    /**
     * Hari kerja dari awal bulan sampai hari ini, mengikuti pengaturan
     * dashboard (bawaan Senin-Jumat).
     *
     * @param  array<int, int>|null  $weekDays
     */
    private function workDaysSoFar(CarbonImmutable $start, CarbonImmutable $end, ?array $weekDays): int
    {
        if (! is_array($weekDays) || $weekDays === []) {
            $weekDays = [1, 2, 3, 4, 5];
        }

        $weekDays = array_map(fn (mixed $day): int => (int) $day, $weekDays);

        $count = 0;

        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            if (in_array($date->dayOfWeek, $weekDays, true)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Titik data grafik kecil di tiap stat: 7 hari terakhir sampai akhir
     * rentang filter. Hari tanpa sampel ditulis 0 agar garis tetap utuh.
     *
     * @return array{sessions: array<int, int>, rqc_rate: array<int, float>, tqc_rate: array<int, float>, tqc_rows: array<int, int>}
     */
    private function sevenDayTrend(DashboardFilters $filters): array
    {
        $weekFilters = $filters->withDates($filters->dateTo->subDays(6), $filters->dateTo);

        $rqcSeries = app(RqcDashboardService::class)->series($weekFilters);

        $tqcDefects = $this->byDay($this->tqcDefectQuery($weekFilters)
            ->selectRaw('tqc_inspections.inspected_date as day')
            ->selectRaw('SUM(tqc_defects.qty) as total')
            ->groupBy('tqc_inspections.inspected_date')
            ->pluck('total', 'day'));

        $tqcSamples = $this->byDay($this->tqcSampleQuery($weekFilters)
            ->selectRaw('check_date as day')
            ->selectRaw('SUM(qty_check) as total')
            ->groupBy('check_date')
            ->pluck('total', 'day'));

        $tqcRows = $this->byDay($this->tqcSampleQuery($weekFilters)
            ->selectRaw('check_date as day')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('check_date')
            ->pluck('total', 'day'));

        $sessions = [];
        $rqcRate = [];
        $tqcRate = [];
        $rows = [];

        foreach ($rqcSeries as $bucket) {
            $day = (string) $bucket['start'];
            $sample = (int) ($tqcSamples[$day] ?? 0);
            $defect = (int) ($tqcDefects[$day] ?? 0);

            $sessions[] = (int) $bucket['sessions'];
            $rqcRate[] = $bucket['defect_rate'] === null ? 0.0 : round($bucket['defect_rate'] * 100, 2);
            $tqcRate[] = $sample > 0 ? round($defect / $sample * 100, 2) : 0.0;
            $rows[] = (int) ($tqcRows[$day] ?? 0);
        }

        return [
            'sessions' => $sessions,
            'rqc_rate' => $rqcRate,
            'tqc_rate' => $tqcRate,
            'tqc_rows' => $rows,
        ];
    }

    /**
     * @param  Collection<int|string, mixed>  $rows
     * @return array<string, mixed>
     */
    private function byDay(Collection $rows): array
    {
        $result = [];

        foreach ($rows as $day => $value) {
            $key = $day instanceof \DateTimeInterface
                ? $day->format('Y-m-d')
                : CarbonImmutable::parse($day)->toDateString();

            $result[$key] = $value;
        }

        return $result;
    }
}
