<?php

namespace App\Filament\Resources\TqcDailyChecks\Widgets;

use App\Models\Cell;
use App\Models\DashboardSetting;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cakupan penyebut bulan berjalan per cell.
 *
 * Membantu melihat cell mana yang tanggal produksinya belum tercatat, supaya
 * penyebut TQC tidak diam-diam kurang. Hari tanpa baris dianggap tidak
 * berproduksi (bukan 0 defect).
 */
class TqcCoverageTable extends TableWidget
{
    protected static ?string $heading = 'Cakupan penyebut bulan ini';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    protected function getTableQuery(): Builder
    {
        $start = CarbonImmutable::today()->startOfMonth()->toDateString();
        $end = CarbonImmutable::today()->endOfMonth()->toDateString();

        return Cell::query()
            ->select(['cells.id', 'cells.name', 'cells.factory'])
            ->selectRaw(
                'COALESCE((SELECT COUNT(DISTINCT check_date) FROM tqc_daily_checks
                    WHERE tqc_daily_checks.cell_id = cells.id
                    AND check_date BETWEEN ? AND ?), 0) as recorded_days',
                [$start, $end],
            )
            ->selectRaw(
                "COALESCE((SELECT GROUP_CONCAT(DISTINCT DATE_FORMAT(check_date, '%Y-%m-%d') ORDER BY check_date)
                    FROM tqc_daily_checks
                    WHERE tqc_daily_checks.cell_id = cells.id
                    AND check_date BETWEEN ? AND ?), '') as recorded_dates",
                [$start, $end],
            )
            ->selectRaw(
                'COALESCE((SELECT SUM(qty_check) FROM tqc_daily_checks
                    WHERE tqc_daily_checks.cell_id = cells.id
                    AND check_date BETWEEN ? AND ?), 0) as qty_check_total',
                [$start, $end],
            )
            ->orderBy('cells.name');
    }

    /**
     * @return array<int, TextColumn>
     */
    protected function getTableColumns(): array
    {
        return [
            TextColumn::make('name')
                ->label('Cell')
                ->searchable()
                ->sortable(),
            TextColumn::make('factory')
                ->label('Factory')
                ->placeholder('-')
                ->toggleable(),
            TextColumn::make('recorded_days')
                ->label('Hari tercatat')
                ->badge()
                ->color(fn (int $state): string => $state === 0 ? 'danger' : 'success')
                ->alignCenter(),
            TextColumn::make('expected_days')
                ->label('Hari kerja s.d. hari ini')
                ->state(fn (): int => count($this->expectedDates()))
                ->alignCenter(),
            TextColumn::make('missing_dates')
                ->label('Tanggal bolong')
                ->state(fn (mixed $record): string => $this->missingLabel($record))
                ->badge()
                ->color(fn (mixed $record): string => $this->missingDates($record) === [] ? 'success' : 'warning')
                ->wrap(),
            TextColumn::make('qty_check_total')
                ->label('Total qty check')
                ->numeric()
                ->alignEnd(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function expectedDates(): array
    {
        $today = CarbonImmutable::today();
        $cursor = $today->startOfMonth();
        $monthEnd = $today->endOfMonth();
        $end = $monthEnd->greaterThan($today) ? $today : $monthEnd;

        $workDays = DashboardSetting::current()->week_days;
        $workDays = is_array($workDays) && $workDays !== [] ? array_map('intval', $workDays) : [1, 2, 3, 4, 5];

        $dates = [];

        while ($cursor->lessThanOrEqualTo($end)) {
            if (in_array($cursor->dayOfWeekIso, $workDays, true)) {
                $dates[] = $cursor->toDateString();
            }

            $cursor = $cursor->addDay();
        }

        return $dates;
    }

    /**
     * @return array<int, string>
     */
    private function missingDates(mixed $record): array
    {
        $recorded = array_filter(explode(',', (string) ($record->recorded_dates ?? '')));

        return array_values(array_diff($this->expectedDates(), $recorded));
    }

    private function missingLabel(mixed $record): string
    {
        $missing = $this->missingDates($record);

        if ($missing === []) {
            return 'Lengkap';
        }

        return implode(', ', array_map(
            fn (string $date): string => CarbonImmutable::parse($date)->format('d M'),
            $missing,
        ));
    }
}
