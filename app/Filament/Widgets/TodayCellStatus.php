<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Filament\Widgets\Concerns\UsesDashboardFilters;
use App\Models\Cell;
use App\Models\DashboardSetting;
use App\Models\Setting;
use App\Support\DashboardFilters;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Status input RQC hari ini per cell. Cell tanpa sesi tetap tampil paling atas
 * supaya admin langsung tahu mana yang belum diisi.
 */
class TodayCellStatus extends TableWidget
{
    use InteractsWithPageFilters;
    use UsesDashboardFilters;

    protected static ?int $sort = 4;

    protected ?string $pollingInterval = '60s';

    public function table(Table $table): Table
    {
        $filters = $this->dashboardFilters();
        $today = CarbonImmutable::today();
        $sampleSize = max(1, (int) Setting::get('rqc_sample_size', 20));
        $threshold = max(0.0, (float) DashboardSetting::current()->daily_defect_threshold) / 100;
        $notInput = $this->cellsWithoutInput($filters, $today);

        return $table
            ->heading(new HtmlString(e('Status input RQC hari ini').' '.Blade::render(
                '<x-filament::badge :color="$color">{{ $text }}</x-filament::badge>',
                [
                    'color' => $notInput > 0 ? 'danger' : 'success',
                    'text' => $notInput > 0 ? $notInput.' cell belum input' : 'Semua cell terisi',
                ],
            )))
            ->description('Klik baris untuk melihat sesi hari ini. Target 2 sesi per area.')
            ->defaultSort('sessions')
            ->paginated([5])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (Cell $record): string => RqcInspectionResource::getUrl('index', [
                'tableFilters' => [
                    'cell_id' => ['value' => (string) $record->getKey()],
                    'inspected_date' => [
                        'from' => $today->toDateString(),
                        'until' => $today->toDateString(),
                    ],
                ],
            ]))
            ->columns([
                TextColumn::make('name')
                    ->label('Cell')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('factory')
                    ->label('Pabrik')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('area_names')
                    ->label('Area hari ini')
                    ->placeholder('—'),
                TextColumn::make('sessions')
                    ->label('Sesi')
                    ->badge()
                    ->alignCenter()
                    ->color(fn (Cell $record): string => match (true) {
                        (int) $record->sessions === 0 => 'danger',
                        (int) $record->sessions < max(1, (int) $record->areas) * 2 => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('sample')
                    ->label('Sampel')
                    ->alignCenter()
                    ->state(fn (Cell $record): int => (int) $record->sessions * $sampleSize)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('defect')
                    ->label('Defect')
                    ->alignCenter()
                    ->state(fn (Cell $record): int => (int) $record->defect)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('defect_rate')
                    ->label('Defect rate')
                    ->badge()
                    ->alignCenter()
                    ->state(function (Cell $record) use ($sampleSize): ?string {
                        $sample = (int) $record->sessions * $sampleSize;

                        if ($sample === 0) {
                            return null;
                        }

                        return number_format((int) $record->defect / $sample * 100, 1, ',', '.').'%';
                    })
                    ->color(function (Cell $record) use ($sampleSize, $threshold): string {
                        $sample = (int) $record->sessions * $sampleSize;

                        if ($sample === 0) {
                            return 'gray';
                        }

                        return ((int) $record->defect / $sample) > $threshold ? 'danger' : 'success';
                    }),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(function (Cell $record): string {
                        $sessions = (int) $record->sessions;

                        if ($sessions === 0) {
                            return 'Belum input';
                        }

                        return $sessions >= max(1, (int) $record->areas) * 2 ? 'Lengkap' : 'Sebagian';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Lengkap' => 'success',
                        'Sebagian' => 'warning',
                        default => 'danger',
                    }),
            ]);
    }

    protected function getTableQuery(): Builder
    {
        $filters = $this->dashboardFilters();
        $today = CarbonImmutable::today()->toDateString();

        return Cell::query()
            ->leftJoin('rqc_inspections', function (JoinClause $join) use ($today, $filters): void {
                $join->on('rqc_inspections.cell_id', '=', 'cells.id')
                    ->where('rqc_inspections.inspected_date', '=', $today)
                    ->when($filters->modelId, fn (JoinClause $join, int $id) => $join->where('rqc_inspections.model_id', '=', $id));
            })
            ->when($filters->cellId, fn (Builder $query, int $id): Builder => $query->where('cells.id', $id))
            ->leftJoin('rqc_items', 'rqc_items.rqc_inspection_id', '=', 'rqc_inspections.id')
            ->leftJoin('areas', 'areas.id', '=', 'rqc_inspections.area_id')
            ->groupBy('cells.id', 'cells.name', 'cells.factory')
            ->select('cells.id')
            ->selectRaw('cells.name as name')
            ->selectRaw('cells.factory as factory')
            ->selectRaw('COUNT(DISTINCT rqc_inspections.id) as sessions')
            ->selectRaw('COUNT(DISTINCT rqc_inspections.area_id) as areas')
            ->selectRaw('COALESCE(GROUP_CONCAT(DISTINCT areas.name ORDER BY areas.name SEPARATOR ", "), "—") as area_names')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect');
    }

    /**
     * Jumlah cell yang belum punya sesi RQC pada tanggal ini, mengikuti filter.
     */
    private function cellsWithoutInput(DashboardFilters $filters, CarbonImmutable $today): int
    {
        return Cell::query()
            ->when($filters->cellId, fn (Builder $query, int $id): Builder => $query->where('cells.id', $id))
            ->whereNotExists(function ($query) use ($filters, $today): void {
                $query->select(DB::raw(1))
                    ->from('rqc_inspections')
                    ->whereColumn('rqc_inspections.cell_id', 'cells.id')
                    ->where('rqc_inspections.inspected_date', $today->toDateString())
                    ->when($filters->modelId, fn ($query, int $id) => $query->where('rqc_inspections.model_id', $id));
            })
            ->count();
    }
}
