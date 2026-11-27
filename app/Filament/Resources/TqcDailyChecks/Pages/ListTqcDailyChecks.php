<?php

namespace App\Filament\Resources\TqcDailyChecks\Pages;

use App\Filament\Resources\TqcDailyChecks\TqcDailyCheckResource;
use App\Filament\Resources\TqcDailyChecks\Widgets\TqcCoverageTable;
use App\Models\TqcDailyCheck;
use App\Support\Tqc\ProductionDates;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;

class ListTqcDailyChecks extends ListRecords
{
    protected static string $resource = TqcDailyCheckResource::class;

    protected static ?string $title = 'Kalender Produksi TQC';

    private const WEEKDAY_OPTIONS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon(Heroicon::OutlinedPlus)
                ->color('primary')
                ->label('Tambah satu hari'),
            Action::make('addPeriod')
                ->label('Tambah periode')
                ->color('warning')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->modalDescription('Isi periode dan hari kerja: daftar tanggal muncul otomatis. Hapus baris hari jeda dan sesuaikan jamnya sebelum disimpan.')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Simpan tanggal')
                ->form([
                    Select::make('cell_id')
                        ->label('Cell')
                        ->relationship('cell', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    Select::make('model_id')
                        ->label('Model')
                        ->relationship('model', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),
                    TextInput::make('target_per_hour')
                        ->label('Target per jam')
                        ->integer()
                        ->minValue(1)
                        ->default(120)
                        ->required()
                        ->suffix('pcs'),
                    DatePicker::make('date_from')
                        ->label('Dari tanggal')
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => $this->fillDays($get, $set)),
                    DatePicker::make('date_to')
                        ->label('Sampai tanggal')
                        ->live()
                        ->afterOrEqual('date_from')
                        ->afterStateUpdated(fn (Get $get, Set $set) => $this->fillDays($get, $set)),
                    CheckboxList::make('weekdays')
                        ->label('Hari kerja')
                        ->options(self::WEEKDAY_OPTIONS)
                        ->columns(4)
                        ->live()
                        ->default([1, 2, 3, 4, 5])
                        ->afterStateUpdated(fn (Get $get, Set $set) => $this->fillDays($get, $set)),
                    TextInput::make('hours')
                        ->label('Jam kerja bawaan')
                        ->helperText('Dipakai saat daftar tanggal dibuat; mengubahnya ikut memperbarui semua baris.')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(24)
                        ->live()
                        ->default(8)
                        ->afterStateUpdated(fn (Get $get, Set $set) => $this->fillDays($get, $set)),
                    Repeater::make('days')
                        ->label('Tanggal yang dicatat')
                        ->helperText('Hapus baris untuk hari jeda. Tanggal yang sudah punya model lain di cell ini akan dilewati.')
                        ->schema([
                            DatePicker::make('date')
                                ->label('Tanggal')
                                ->required(),
                            TextInput::make('hours')
                                ->label('Jam kerja')
                                ->integer()
                                ->minValue(1)
                                ->maxValue(24)
                                ->default(8)
                                ->required(),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('Tambah tanggal')
                        ->reorderable(false)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $created = 0;
                    $existed = 0;
                    $duplicates = 0;
                    $conflicts = [];
                    $seen = [];

                    foreach ($data['days'] ?? [] as $day) {
                        $date = $day['date'] ?? null;

                        if (blank($date)) {
                            continue;
                        }

                        if (isset($seen[$date])) {
                            $duplicates++;

                            continue;
                        }

                        $seen[$date] = true;

                        $otherModel = TqcDailyCheck::query()
                            ->whereDate('check_date', $date)
                            ->where('cell_id', $data['cell_id'])
                            ->where('model_id', '!=', $data['model_id'])
                            ->exists();

                        if ($otherModel) {
                            $conflicts[] = CarbonImmutable::parse($date)->format('d M');

                            continue;
                        }

                        $check = TqcDailyCheck::query()->firstOrCreate(
                            [
                                'check_date' => $date,
                                'cell_id' => $data['cell_id'],
                                'model_id' => $data['model_id'],
                            ],
                            [
                                'target_per_hour' => $data['target_per_hour'],
                                'hours' => $day['hours'] ?? 8,
                                'origin' => TqcDailyCheck::ORIGIN_MANUAL,
                            ],
                        );

                        $check->wasRecentlyCreated ? $created++ : $existed++;
                    }

                    $notes = [];

                    if ($existed > 0) {
                        $notes[] = $existed.' tanggal sudah tercatat, dilewati.';
                    }

                    if ($duplicates > 0) {
                        $notes[] = $duplicates.' tanggal dobel di daftar, dilewati.';
                    }

                    if ($conflicts !== []) {
                        $notes[] = 'Dilewati karena cell sudah punya model lain: '.implode(', ', $conflicts).'. Bagi jamnya lewat ubah baris.';
                    }

                    $notification = Notification::make()
                        ->title($created.' hari produksi ditambahkan')
                        ->body($notes === [] ? null : implode(' ', $notes));

                    $conflicts === [] ? $notification->success() : $notification->warning();

                    $notification->send();
                }),
        ];
    }

    /**
     * Isi ulang daftar tanggal dari periode + hari kerja yang dipilih.
     */
    private function fillDays(Get $get, Set $set): void
    {
        $from = $get('date_from');
        $to = $get('date_to');

        if (blank($from) || blank($to)) {
            return;
        }

        $rows = ProductionDates::rows(
            (string) $from,
            (string) $to,
            array_map('intval', $get('weekdays') ?? [1, 2, 3, 4, 5]),
            (int) ($get('hours') ?: 8),
        );

        $set('days', $rows);
    }

    /**
     * @return array<int, class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            TqcCoverageTable::class,
        ];
    }
}
