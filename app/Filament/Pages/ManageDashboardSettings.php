<?php

namespace App\Filament\Pages;

use App\Models\DashboardSetting;
use App\Support\DashboardWidgets;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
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
        $this->form->fill($this->formState(DashboardSetting::current()));
    }

    public function getSubheading(): string
    {
        return 'Atur tampilan dashboard auditor. Perubahan di sini tidak mengubah setup input RQC.';
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('openDashboard')
                ->label('Buka dashboard')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url('/')
                ->openUrlInNewTab(),
            Action::make('resetDefaults')
                ->label('Kembalikan bawaan')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Kembalikan pengaturan ke bawaan?')
                ->modalDescription('Nilai di formulir akan diganti dengan bawaan, termasuk visibilitas widget. Klik Simpan pengaturan untuk menerapkan.')
                ->modalSubmitActionLabel('Muat bawaan')
                ->action(function (): void {
                    $this->form->fill($this->formState(new DashboardSetting(DashboardSetting::defaults())));

                    Notification::make()
                        ->title('Nilai bawaan dimuat')
                        ->body('Periksa kembali lalu simpan untuk menerapkan.')
                        ->info()
                        ->send();
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Skala grafik')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->description('Lebar chart mengikuti jumlah tanggal/bar. Chart bisa digeser horizontal bila tidak muat di kartu; tanggal tidak disembunyikan.')
                    ->schema([
                        TextInput::make('chart_point_width')
                            ->label('Jarak per tanggal/bar (px)')
                            ->integer()
                            ->minValue(DashboardSetting::CHART_POINT_WIDTH_MIN)
                            ->maxValue(DashboardSetting::CHART_POINT_WIDTH_MAX)
                            ->required()
                            ->helperText('Semakin besar, semakin lega jarak antar tanggal/bar. Chart tetap bisa digeser dan semua tanggal tetap tampil.'),
                    ]),
                Section::make('Ambang defect')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->description('Garis batas pada grafik dan warna peringatan. Nilai dalam persen.')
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
                    ])
                    ->columns(2),
                Section::make('Batas baris')
                    ->icon(Heroicon::OutlinedListBullet)
                    ->description('Banyak baris pada panel top defect/proses dan daftar temuan Immediate Action.')
                    ->schema([
                        TextInput::make('panel_row_limit')
                            ->label('Jumlah baris panel area (RQC/TQC)')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(20)
                            ->required()
                            ->helperText('Sisanya digabung menjadi satu baris "Lainnya" agar panel tetap lega.'),
                        TextInput::make('top_defect_limit')
                            ->label('Jumlah baris detail/top defect')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(50)
                            ->required(),
                        TextInput::make('findings_limit')
                            ->label('Jumlah temuan Immediate Action')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(500)
                            ->required(),
                    ])
                    ->columns(2),
                Section::make('Widget Ringkasan')
                    ->icon(Heroicon::OutlinedSquares2x2)
                    ->description('Panel yang ditampilkan di /dashboard. Urutan mengikuti layout tetap.')
                    ->collapsible()
                    ->schema([
                        CheckboxList::make('summary_widgets')
                            ->label('Panel yang ditampilkan')
                            ->options(DashboardWidgets::summary())
                            ->columns(2)
                            ->helperText('Panel yang tidak dicentang disembunyikan dari dashboard.'),
                    ]),
                Section::make('Widget RQC')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->description('Panel yang ditampilkan di /dashboard/rqc. Urutan mengikuti layout tetap.')
                    ->collapsible()
                    ->schema([
                        CheckboxList::make('rqc_widgets')
                            ->label('Panel yang ditampilkan')
                            ->options(DashboardWidgets::rqc())
                            ->columns(2)
                            ->helperText('Panel yang tidak dicentang disembunyikan dari RQC Inline.'),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        DashboardSetting::stored()->update([
            'daily_defect_threshold' => (float) $data['daily_defect_threshold'],
            'weekly_defect_threshold' => (float) $data['weekly_defect_threshold'],
            'chart_point_width' => min(
                max((int) $data['chart_point_width'], DashboardSetting::CHART_POINT_WIDTH_MIN),
                DashboardSetting::CHART_POINT_WIDTH_MAX,
            ),
            'top_defect_limit' => max(1, (int) $data['top_defect_limit']),
            'findings_limit' => max(1, (int) $data['findings_limit']),
            'panel_row_limit' => max(1, (int) $data['panel_row_limit']),
            'summary_widgets' => DashboardWidgets::normalize('summary', (array) ($data['summary_widgets'] ?? [])),
            'rqc_widgets' => DashboardWidgets::normalize('rqc', (array) ($data['rqc_widgets'] ?? [])),
        ]);

        Notification::make()
            ->title('Pengaturan dashboard disimpan')
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    private function formState(DashboardSetting $settings): array
    {
        return [
            'daily_defect_threshold' => $settings->daily_defect_threshold ?? 20,
            'weekly_defect_threshold' => $settings->weekly_defect_threshold ?? 5,
            'chart_point_width' => $settings->chart_point_width ?? DashboardSetting::CHART_POINT_WIDTH,
            'top_defect_limit' => $settings->top_defect_limit ?? 10,
            'findings_limit' => $settings->findings_limit ?? 20,
            'panel_row_limit' => $settings->panel_row_limit ?? 6,
            'summary_widgets' => DashboardWidgets::normalize('summary', $settings->summary_widgets),
            'rqc_widgets' => DashboardWidgets::normalize('rqc', $settings->rqc_widgets),
        ];
    }
}
