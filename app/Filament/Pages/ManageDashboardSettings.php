<?php

namespace App\Filament\Pages;

use App\Models\DashboardSetting;
use App\Support\DashboardFilters;
use App\Support\DashboardWidgets;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Pengaturan tampilan dashboard, terpisah dari setup input RQC.
 *
 * @property-read Schema $form
 */
class ManageDashboardSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|\UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Pengaturan Dashboard';

    protected static ?string $title = 'Pengaturan Dashboard';

    protected static ?string $slug = 'dashboard-settings';

    protected string $view = 'filament.pages.dashboard-settings';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function mount(): void
    {
        $settings = DashboardSetting::current();

        $this->form->fill([
            'default_range_days' => $settings->default_range_days,
            'default_period' => $settings->default_period,
            'daily_defect_threshold' => $settings->daily_defect_threshold,
            'weekly_defect_threshold' => $settings->weekly_defect_threshold,
            'week_days' => $settings->week_days ?? [1, 2, 3, 4, 5],
            'top_defect_limit' => $settings->top_defect_limit,
            'findings_limit' => $settings->findings_limit,
            'summary_widgets' => $this->widgetRows($settings->summary_widgets, 'summary'),
            'rqc_widgets' => $this->widgetRows($settings->rqc_widgets, 'rqc'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Rentang dan periode')
                    ->description('Nilai awal saat dashboard dibuka tanpa filter di URL.')
                    ->schema([
                        TextInput::make('default_range_days')
                            ->label('Rentang bawaan (hari)')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(3650)
                            ->required()
                            ->helperText('Contoh 30: dari hari ini sampai 29 hari ke belakang.'),
                        Select::make('default_period')
                            ->label('Tampilan bawaan')
                            ->options(DashboardFilters::PERIODS)
                            ->required(),
                    ])
                    ->columns(2),
                Section::make('Ambang defect')
                    ->description('Garis batas pada grafik dan warna peringatan.')
                    ->schema([
                        TextInput::make('daily_defect_threshold')
                            ->label('Ambang harian (%)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(0.1)
                            ->required()
                            ->suffix('%'),
                        TextInput::make('weekly_defect_threshold')
                            ->label('Ambang mingguan/bulanan (%)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(0.1)
                            ->required()
                            ->suffix('%'),
                        CheckboxList::make('week_days')
                            ->label('Hari kerja untuk mode mingguan')
                            ->options([
                                1 => 'Senin',
                                2 => 'Selasa',
                                3 => 'Rabu',
                                4 => 'Kamis',
                                5 => 'Jumat',
                                6 => 'Sabtu',
                                7 => 'Minggu',
                            ])
                            ->columns(4)
                            ->required()
                            ->helperText('Data di luar hari kerja diabaikan saat mode mingguan.'),
                    ])
                    ->columns(2),
                Section::make('Daftar dan temuan')
                    ->schema([
                        TextInput::make('top_defect_limit')
                            ->label('Jumlah top defect')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(50)
                            ->required(),
                        TextInput::make('findings_limit')
                            ->label('Jumlah temuan terbaru')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->required(),
                    ])
                    ->columns(2),
                Section::make('Widget Ringkasan')
                    ->description('Seret untuk mengubah urutan, matikan untuk menyembunyikan.')
                    ->schema([
                        Repeater::make('summary_widgets')
                            ->label('')
                            ->schema([
                                Select::make('key')
                                    ->label('Widget')
                                    ->options(DashboardWidgets::summary())
                                    ->required(),
                                Toggle::make('visible')
                                    ->label('Tampilkan')
                                    ->default(true),
                            ])
                            ->columns(2)
                            ->reorderable()
                            ->addable(false)
                            ->deletable(false)
                            ->itemLabel(fn (array $state): ?string => DashboardWidgets::summary()[$state['key'] ?? ''] ?? null),
                    ]),
                Section::make('Widget RQC')
                    ->description('Urutan dan visibilitas panel di halaman /dashboard/rqc.')
                    ->schema([
                        Repeater::make('rqc_widgets')
                            ->label('')
                            ->schema([
                                Select::make('key')
                                    ->label('Widget')
                                    ->options(DashboardWidgets::rqc())
                                    ->required(),
                                Toggle::make('visible')
                                    ->label('Tampilkan')
                                    ->default(true),
                            ])
                            ->columns(2)
                            ->reorderable()
                            ->addable(false)
                            ->deletable(false)
                            ->itemLabel(fn (array $state): ?string => DashboardWidgets::rqc()[$state['key'] ?? ''] ?? null),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        DashboardSetting::stored()->update([
            'default_range_days' => max(1, (int) $data['default_range_days']),
            'default_period' => $data['default_period'],
            'daily_defect_threshold' => (float) $data['daily_defect_threshold'],
            'weekly_defect_threshold' => (float) $data['weekly_defect_threshold'],
            'week_days' => array_map('intval', $data['week_days'] ?? []),
            'top_defect_limit' => max(1, (int) $data['top_defect_limit']),
            'findings_limit' => max(1, (int) $data['findings_limit']),
            'summary_widgets' => $this->visibleKeys($data['summary_widgets'] ?? []),
            'rqc_widgets' => $this->visibleKeys($data['rqc_widgets'] ?? []),
        ]);

        Notification::make()
            ->title('Pengaturan dashboard disimpan')
            ->success()
            ->send();
    }

    /**
     * @param  array<int, string>|null  $stored
     * @return array<int, array{key: string, visible: bool}>
     */
    private function widgetRows(?array $stored, string $group): array
    {
        $options = DashboardWidgets::options($group);
        $order = is_array($stored) ? $stored : DashboardWidgets::defaults($group);
        $visible = array_values(array_intersect($order, array_keys($options)));

        // Widget yang ditambahkan setelah pengaturan disimpan tetap muncul.
        foreach (array_keys($options) as $key) {
            if (! in_array($key, $visible, true)) {
                $visible[] = $key;
            }
        }

        $rows = [];

        foreach ($visible as $key) {
            if (! isset($options[$key])) {
                continue;
            }

            $rows[] = [
                'key' => $key,
                'visible' => is_array($stored)
                    ? in_array($key, $stored, true)
                    : true,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function visibleKeys(array $rows): array
    {
        return collect($rows)
            ->filter(fn (array $row): bool => (bool) ($row['visible'] ?? false) && filled($row['key'] ?? null))
            ->pluck('key')
            ->unique()
            ->values()
            ->all();
    }
}
