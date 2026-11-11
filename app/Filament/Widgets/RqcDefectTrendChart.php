<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsesDashboardFilters;
use App\Models\DashboardSetting;
use App\Services\RqcDashboardService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Tren defect rate harian RQC sesuai filter dashboard. Sampel = sesi x 20,
 * defect dijumlahkan dulu sebelum dibagi.
 */
class RqcDefectTrendChart extends ChartWidget
{
    use InteractsWithPageFilters;
    use UsesDashboardFilters;

    protected static ?int $sort = 2;

    protected ?string $heading = 'Tren defect rate RQC';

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
        $series = app(RqcDashboardService::class)->series($filters);

        $labels = [];
        $rates = [];

        foreach ($series as $bucket) {
            $labels[] = $bucket['label'];
            $rates[] = $bucket['defect_rate'] === null ? null : round($bucket['defect_rate'] * 100, 2);
        }

        $threshold = max(0.0, (float) DashboardSetting::current()->daily_defect_threshold);

        return [
            'datasets' => [
                [
                    'label' => 'RQC',
                    'data' => $rates,
                    'borderColor' => '#2563eb',
                    'backgroundColor' => 'rgba(37, 99, 235, 0.12)',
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
}
