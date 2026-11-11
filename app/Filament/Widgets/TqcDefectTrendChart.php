<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsesDashboardFilters;
use App\Models\DashboardSetting;
use Carbon\CarbonImmutable;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Collection;

/**
 * Tren defect rate harian TQC sesuai filter dashboard. Penyebut diambil dari
 * kalender produksi (bukan qty_check file); hari tanpa kalender dilewati (null).
 */
class TqcDefectTrendChart extends ChartWidget
{
    use InteractsWithPageFilters;
    use UsesDashboardFilters;

    private const MONTHS_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    protected static ?int $sort = 3;

    protected ?string $heading = 'Tren defect rate TQC';

    protected ?string $maxHeight = '280px';

    protected ?string $pollingInterval = '60s';

    public function getDescription(): string
    {
        return $this->dashboardFilters()->rangeLabel().' · per hari';
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $filters = $this->dashboardFilters();

        $defects = $this->byDay($this->tqcDefectQuery($filters)
            ->selectRaw('tqc_inspections.inspected_date as day')
            ->selectRaw('SUM(tqc_defects.qty) as total')
            ->groupBy('tqc_inspections.inspected_date')
            ->pluck('total', 'day'));

        $samples = $this->byDay($this->tqcSampleQuery($filters)
            ->selectRaw('check_date as day')
            ->selectRaw('SUM(qty_check) as total')
            ->groupBy('check_date')
            ->pluck('total', 'day'));

        $labels = [];
        $rates = [];

        for ($date = $filters->dateFrom; $date->lessThanOrEqualTo($filters->dateTo); $date = $date->addDay()) {
            $day = $date->toDateString();
            $sample = (int) ($samples[$day] ?? 0);
            $defect = (int) ($defects[$day] ?? 0);

            $labels[] = $this->dailyLabel($date);
            $rates[] = $sample > 0 ? round($defect / $sample * 100, 2) : null;
        }

        $threshold = max(0.0, (float) DashboardSetting::current()->daily_defect_threshold);

        return [
            'datasets' => [
                [
                    'label' => 'TQC',
                    'data' => $rates,
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.12)',
                    'fill' => false,
                    'tension' => 0.3,
                ],
                [
                    'label' => 'Ambang '.rtrim(rtrim(number_format($threshold, 1, ',', '.'), '0'), ',').'%',
                    'data' => array_fill(0, count($labels), $threshold),
                    'borderColor' => '#ef4444',
                    'borderDash' => [6, 4],
                    'pointRadius' => 0,
                    'fill' => false,
                ],
            ],
            'labels' => $labels,
        ];
    }

    /**
     * Opsi dikirim sebagai RawJs utuh karena callback tick tidak bisa
     * diserialisasi sebagai nilai array biasa (RawJs bersarang jadi "{}").
     */
    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (value) => value + '%',
                        },
                    },
                },
            }
            JS);
    }

    private function dailyLabel(CarbonImmutable $date): string
    {
        return sprintf('%02d %s', $date->day, self::MONTHS_SHORT[(int) $date->month]);
    }

    /**
     * @param  Collection<int|string, mixed>  $rows
     * @return array<string, int>
     */
    private function byDay(Collection $rows): array
    {
        $result = [];

        foreach ($rows as $day => $value) {
            $key = $day instanceof \DateTimeInterface
                ? $day->format('Y-m-d')
                : CarbonImmutable::parse($day)->toDateString();

            $result[$key] = (int) $value;
        }

        return $result;
    }
}
