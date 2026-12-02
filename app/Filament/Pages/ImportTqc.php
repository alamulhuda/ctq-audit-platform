<?php

namespace App\Filament\Pages;

use App\Models\Cell;
use App\Services\TqcCalendarSyncService;
use App\Services\TqcImportService;
use App\Support\Tqc\TqcParseException;
use App\Support\Tqc\TqcTemplateBuilder;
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
 * Unggah TQC dari CSV ERP: pratinjau lalu impor.
 *
 * Pratinjau tidak menulis apa pun; impor bersifat idempoten sehingga file
 * yang sama boleh diunggah ulang.
 *
 * @property-read Schema $form
 */
class ImportTqc extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|\UnitEnum|null $navigationGroup = 'TQC';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Unggah TQC';

    protected static ?string $title = 'Unggah TQC';

    protected static ?string $slug = 'tqc-import';

    protected string $view = 'filament.pages.import-tqc';

    private const DISK = 'local';

    private const DIRECTORY = 'tqc-imports';

    private const TEMPLATE_DIRECTORY = 'tqc-templates';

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
            Action::make('downloadTqcTemplate')
                ->label('Unduh template XLSX')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => static::canAccess())
                ->action(fn (): BinaryFileResponse => $this->downloadTemplate()),
        ];
    }

    /**
     * Template berisi header + tiga baris contoh; pratinjau file ini lolos.
     */
    public function downloadTemplate(): BinaryFileResponse
    {
        $disk = Storage::disk(self::DISK);
        $disk->makeDirectory(self::TEMPLATE_DIRECTORY);
        $this->pruneTemplates($disk);

        $relative = self::TEMPLATE_DIRECTORY.'/template-tqc-'.now()->format('Ymd-His-u').'.xlsx';
        $absolute = $disk->path($relative);

        (new TqcTemplateBuilder(
            factories: Cell::query()->select('factory')->distinct()->orderBy('factory')->pluck('factory')->all(),
            cells: Cell::query()->orderBy('name')->pluck('name')->unique()->values()->all(),
        ))->write($absolute);

        return response()->download($absolute, 'template-impor-tqc.xlsx')->deleteFileAfterSend();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Berkas TQC')
                    ->description('Ekspor TQC dari ERP dalam format CSV atau XLSX. Untuk XLSX, sheet pertama yang dibaca. Belum punya file? Unduh template XLSX lewat tombol di kanan atas.')
                    ->schema([
                        FileUpload::make('file')
                            ->label('File CSV/XLSX')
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
     * Nama method sengaja tidak "preview" karena bentrok dengan properti
     * publik `$preview`, sehingga Livewire tidak pernah memanggilnya.
     */
    public function runPreview(TqcImportService $service): void
    {
        $relative = $this->resolvePath();

        if ($relative === null) {
            return;
        }

        $this->result = null;

        try {
            $this->preview = $service->preview(Storage::disk(self::DISK)->path($relative));
        } catch (TqcParseException $exception) {
            $this->preview = null;

            Notification::make()
                ->title('File tidak bisa dibaca')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function import(TqcImportService $service): void
    {
        $relative = $this->resolvePath();

        if ($relative === null) {
            return;
        }

        $absolute = Storage::disk(self::DISK)->path($relative);

        try {
            $import = $service->import($absolute, $this->fileName($relative), auth()->user());
        } catch (TqcParseException $exception) {
            Notification::make()
                ->title('Impor dibatalkan')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->preview = null;
        $this->result = [
            'file_name' => $import->file_name,
            'rows_read' => $import->rows_read,
            'rows_imported' => $import->rows_imported,
            'rows_created' => $import->rows_created,
            'rows_skipped' => $import->rows_skipped,
            'rows_failed' => $import->rows_failed,
            'defect_qty' => $import->defect_qty,
            'unmapped_articles' => app(TqcCalendarSyncService::class)->unmappedArticleCodes(10),
            'pending_calendar' => app(TqcCalendarSyncService::class)->pendingCount(),
        ];

        Storage::disk(self::DISK)->delete($relative);
        $this->form->fill();

        Notification::make()
            ->title('Impor TQC selesai')
            ->body($import->rows_imported.' baris diproses, '.$import->rows_created.' pemeriksaan baru. Kalender TQC tidak diubah otomatis; sinkronkan setelah artikel dipetakan ke model.')
            ->success()
            ->send();
    }

    /**
     * Bersihkan template sisa unduhan lama supaya folder tidak menumpuk.
     */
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
                ->title('Pilih file CSV dulu')
                ->warning()
                ->send();

            return null;
        }

        $disk = Storage::disk(self::DISK);

        if (! $disk->exists($file)) {
            Notification::make()
                ->title('File tidak ditemukan')
                ->body('Unggah ulang file CSV.')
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

    /**
     * FileUpload menyimpan state sebagai array meski hanya satu berkas.
     */
    private function firstPath(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = array_values($value)[0] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
