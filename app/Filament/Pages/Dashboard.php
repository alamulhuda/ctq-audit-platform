<?php

namespace App\Filament\Pages;

use App\Models\Cell;
use App\Models\Model as ProductionModel;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Dashboard admin dengan filter bersama untuk semua widget.
 *
 * Statistik dan tren mengikuti rentang tanggal + filter; tabel status cell
 * selalu hari ini agar tetap jadi daftar kerja, tetapi sesinya mengikuti
 * filter model/cell.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Dashboard';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Filter')
                    ->description('Kosongkan untuk semua. Rentang tanggal bawaan 14 hari terakhir.')
                    ->columnSpanFull()
                    ->columns([
                        'md' => 2,
                        'xl' => 4,
                    ])
                    ->schema([
                        Select::make('model_id')
                            ->label('Model')
                            ->options(fn (): array => ProductionModel::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->placeholder('Semua model'),
                        Select::make('cell_id')
                            ->label('Cell')
                            ->options(fn (): array => Cell::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->placeholder('Semua cell'),
                        DatePicker::make('date_from')
                            ->label('Dari')
                            ->default(CarbonImmutable::today()->subDays(13)),
                        DatePicker::make('date_to')
                            ->label('Sampai')
                            ->default(CarbonImmutable::today()),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetFilters')
                ->label('Reset filter')
                ->icon('heroicon-m-arrow-path')
                ->color('gray')
                ->visible(fn (): bool => filled($this->filters))
                ->action(function (): void {
                    $this->filters = null;
                    $this->getFiltersForm()->fill([]);
                }),
        ];
    }
}
