<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\Area;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\User;
use App\Services\RqcImportService;
use App\Support\Rqc\RqcParseException;
use App\Support\Rqc\RqcTemplateBuilder;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unggah data RQC dari XLSX/XLS/CSV: pratinjau lalu impor.
 *
 * Pratinjau tidak menulis apa pun ke database; impor memakai RqcInspectionService,
 * melewati sesi yang sudah ada (skip), dan membuat PO baru secara otomatis bila
 * nomor PO belum terdaftar. Kolom foto defect & foto action plan tidak diimpor.
 *
 * @property-read Schema $form
 */
class ImportRqc extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|\UnitEnum|null $navigationGroup = 'RQC';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Unggah RQC';

    protected static ?string $title = 'Unggah RQC';

    protected static ?string $slug = 'rqc-import';

    protected string $view = 'filament.pages.import-rqc';

    private const DISK = 'local';

    private const DIRECTORY = 'rqc-imports';

    private const TEMPLATE_DIRECTORY = 'rqc-templates';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $preview = null;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $result = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadRqcTemplate')
                ->label('Unduh template XLSX')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => static::canAccess())
                ->action(fn (): BinaryFileResponse => $this->downloadTemplate()),
        ];
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        $disk = Storage::disk(self::DISK);
        $disk->makeDirectory(self::TEMPLATE_DIRECTORY);
        $this->pruneTemplates($disk);

        $relative = self::TEMPLATE_DIRECTORY.'/template-rqc-'.now()->format('Ymd-His-u').'.xlsx';
        $absolute = $disk->path($relative);

        $cells = Cell::query()->orderBy('name')->pluck('name')->unique()->values()->all();
        $models = ProductionModel::query()->where('is_active', true)->orderBy('name')->pluck('name')->all();
        $areas = Area::query()->orderBy('name')->pluck('name')->all();
        $rovings = User::query()
            ->where('role', UserRole::Roving)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['nik', 'name'])
            ->map(fn (User $u): string => filled($u->nik) ? (string) $u->nik : $u->name)
            ->all();

        (new RqcTemplateBuilder(
            cells: $cells,
            models: $models,
            areas: $areas,
            rovings: $rovings,
            exampleRows: $this->buildExampleRows(),
        ))->write($absolute);

        return response()->download($absolute, 'template-impor-rqc.xlsx')->deleteFileAfterSend();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Berkas RQC')
                    ->description('Unggah data RQC dalam format XLSX, XLS, atau CSV (tanpa kolom foto defect & foto action plan). Sheet pertama yang dibaca. Belum punya file? Unduh template XLSX lewat tombol di kanan atas.')
                    ->schema([
                        FileUpload::make('file')
                            ->label('File XLSX/XLS/CSV')
                            ->disk(self::DISK)
                            ->directory(self::DIRECTORY)
                            ->storeFileNamesIn('file_name')
                            ->acceptedFileTypes([
                                'text/csv',
                                'text/plain',
                                'application/csv',
                                'application/vnd.ms-excel',
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            ])
                            ->maxSize(51200)
                            ->required(),
                    ]),
            ]);
    }

    /**
     * Nama method tidak "preview" karena bentrok dengan properti publik `$preview`.
     */
    public function runPreview(RqcImportService $service): void
    {
        $relative = $this->resolvePath();

        if ($relative === null) {
            return;
        }

        $this->result = null;

        try {
            $this->preview = $service->preview(Storage::disk(self::DISK)->path($relative));
        } catch (RqcParseException $exception) {
            $this->preview = null;

            Notification::make()
                ->title('File tidak bisa dibaca')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function import(RqcImportService $service): void
    {
        $relative = $this->resolvePath();

        if ($relative === null) {
            return;
        }

        $absolute = Storage::disk(self::DISK)->path($relative);
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return;
        }

        try {
            $summary = $service->import($absolute, $this->fileName($relative), $actor);
        } catch (RqcParseException $exception) {
            Notification::make()
                ->title('Impor dibatalkan')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->preview = null;
        $this->result = $summary;

        Storage::disk(self::DISK)->delete($relative);
        $this->form->fill();

        Notification::make()
            ->title('Impor RQC selesai')
            ->body($summary['sessions_created'].' sesi baru disimpan, '.$summary['sessions_skipped'].' sesi dilewati (duplikat), '.$summary['pos_created'].' PO baru dibuat.')
            ->success()
            ->send();
    }

    /**
     * Bangun contoh baris dari setup CTQ aktif bila tersedia, supaya file
     * template langsung valid saat dipratinjau.
     *
     * @return array<int, array<int, string>>|null
     */
    private function buildExampleRows(): ?array
    {
        $cell = Cell::query()->orderBy('name')->first();

        $roving = User::query()
            ->where('role', UserRole::Roving)
            ->where('is_active', true)
            ->whereHas('models', fn ($q) => $q
                ->where('models.is_active', true)
                ->whereHas('processes', fn ($p) => $p->where('is_active', true)))
            ->with(['models' => fn ($q) => $q
                ->where('models.is_active', true)
                ->whereHas('processes', fn ($p) => $p->where('is_active', true))
                ->orderBy('name')])
            ->first();

        $model = $roving?->models->first();

        if (! $cell || ! $roving || ! $model) {
            return null;
        }

        $firstProcess = ModelProcess::query()
            ->where('model_id', $model->getKey())
            ->where('is_active', true)
            ->with(['area', 'defects' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->orderBy('area_id')
            ->orderBy('sort_order')
            ->first();

        if (! $firstProcess || ! $firstProcess->area) {
            return null;
        }

        $areaProcesses = ModelProcess::query()
            ->where('model_id', $model->getKey())
            ->where('area_id', $firstProcess->area_id)
            ->where('is_active', true)
            ->with(['defects' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $rovingCode = filled($roving->nik) ? (string) $roving->nik : $roving->name;
        $date = now()->toDateString();
        $rows = [];
        $hasSampleDefect = false;

        foreach ($areaProcesses as $process) {
            $defect = $process->defects->first();

            if (! $hasSampleDefect && $defect) {
                $rows[] = [
                    $date,
                    'Pagi',
                    $cell->name,
                    $model->name,
                    $firstProcess->area->name,
                    'PO-CONTOH-001',
                    '',
                    '500',
                    $rovingCode,
                    '',
                    $process->name,
                    $defect->name,
                    '1',
                    'Contoh akar masalah',
                    'Contoh rencana aksi perbaikan',
                    '5 menit',
                    'Contoh tindakan korektif',
                ];
                $hasSampleDefect = true;
            } else {
                $rows[] = [
                    $date,
                    'Pagi',
                    $cell->name,
                    $model->name,
                    $firstProcess->area->name,
                    'PO-CONTOH-001',
                    '',
                    '500',
                    $rovingCode,
                    '',
                    $process->name,
                    '',
                    '0',
                    '',
                    '',
                    '',
                    '',
                ];
            }
        }

        return $rows !== [] ? $rows : null;
    }

    private function pruneTemplates(FilesystemAdapter $disk): void
    {
        $expired = now()->subHour()->getTimestamp();

        foreach ($disk->files(self::TEMPLATE_DIRECTORY) as $file) {
            if ($disk->lastModified($file) < $expired) {
                $disk->delete($file);
            }
        }
    }

    private function resolvePath(): ?string
    {
        $file = $this->firstPath($this->form->getState()['file'] ?? null);

        if ($file === null) {
            Notification::make()
                ->title('Pilih file XLSX/XLS/CSV dulu')
                ->warning()
                ->send();

            return null;
        }

        $disk = Storage::disk(self::DISK);

        if (! $disk->exists($file)) {
            Notification::make()
                ->title('File tidak ditemukan')
                ->body('Unggah ulang file RQC.')
                ->danger()
                ->send();

            return null;
        }

        return $file;
    }

    private function fileName(string $path): string
    {
        $name = $this->firstPath($this->form->getState()['file_name'] ?? null);

        return $name ?? basename($path);
    }

    private function firstPath(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = array_values($value)[0] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
