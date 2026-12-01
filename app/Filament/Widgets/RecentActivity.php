<?php

namespace App\Filament\Widgets;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Spatie\Activitylog\Models\Activity;

/**
 * Jejak terakhir aplikasi dipakai: perubahan master dan koreksi RQC.
 *
 * Log dibuat otomatis oleh activitylog (master) dan RqcInspectionService
 * (koreksi sesi), jadi widget ini tidak menulis apa pun.
 */
class RecentActivity extends TableWidget
{
    protected static ?int $sort = 8;

    protected ?string $pollingInterval = '60s';

    public function table(Table $table): Table
    {
        $today = Activity::query()->whereDate('created_at', today())->count();

        return $table
            ->heading(new HtmlString(e('Aktivitas terakhir').' '.Blade::render(
                '<x-filament::badge :color="$color">{{ $text }}</x-filament::badge>',
                [
                    'color' => $today > 0 ? 'primary' : 'gray',
                    'text' => $today > 0 ? $today.' hari ini' : 'Belum ada hari ini',
                ],
            )))
            ->description('Perubahan master, koreksi RQC, dan koreksi TQC tercatat otomatis.')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('causer.name')
                    ->label('Oleh')
                    ->placeholder('Sistem'),
                TextColumn::make('event')
                    ->label('Aksi')
                    ->badge()
                    ->state(fn (Activity $record): string => static::actionLabel($record))
                    ->color(fn (Activity $record): string => static::actionColor($record)),
                TextColumn::make('subject_type')
                    ->label('Objek')
                    ->state(fn (Activity $record): string => static::subjectLabel($record))
                    ->wrap(),
                TextColumn::make('properties')
                    ->label('Perubahan')
                    ->state(fn (Activity $record): ?string => static::changesLabel($record))
                    ->placeholder('—')
                    ->tooltip(fn (Activity $record): ?string => static::changesTooltip($record))
                    ->toggleable(),
            ]);
    }

    protected function getTableQuery(): Builder
    {
        return Activity::query()
            ->with(['causer', 'subject'])
            ->latest('created_at');
    }

    protected static function actionLabel(Activity $record): string
    {
        return match ($record->event) {
            'created' => 'Dibuat',
            'updated' => 'Diubah',
            'deleted' => 'Dihapus',
            default => $record->description,
        };
    }

    protected static function actionColor(Activity $record): string
    {
        return match ($record->event) {
            'created' => 'success',
            'updated' => 'warning',
            'deleted' => 'danger',
            default => $record->log_name === 'rqc' ? 'primary' : 'gray',
        };
    }

    /**
     * Nama objek yang bisa dibaca admin, bukan nama kelas PHP.
     */
    protected static function subjectLabel(Activity $record): string
    {
        $type = class_basename((string) $record->subject_type);

        $label = match ($type) {
            'Model' => 'Model',
            'Area' => 'Area',
            'Cell' => 'Cell',
            'CtqType' => 'Tipe CTQ',
            'PurchaseOrder' => 'PO',
            'ModelProcess' => 'Proses model',
            'ProcessDefect' => 'Defect proses',
            'TqcDailyCheck' => 'Kalender TQC',
            'TqcInspection' => 'Pemeriksaan TQC',
            'TqcDefect' => 'Defect TQC',
            'RqcInspection' => 'Sesi RQC',
            default => $type,
        };

        $subject = $record->subject;

        if ($subject === null) {
            return $label;
        }

        $name = match ($type) {
            'PurchaseOrder' => $subject->po_number,
            'TqcInspection' => '#'.$subject->getKey(),
            'TqcDefect' => $subject->defect_name,
            'RqcInspection' => '#'.$subject->getKey(),
            default => $subject->name ?? null,
        };

        return filled($name) ? $label.' · '.$name : $label;
    }

    /**
     * @return array<int, string>
     */
    protected static function changedKeys(Activity $record): array
    {
        $properties = $record->properties?->toArray() ?? [];
        $keys = array_keys($properties['attributes'] ?? $properties['changes'] ?? []);

        return array_values(array_filter(
            $keys,
            fn (string $key): bool => ! in_array($key, ['created_at', 'updated_at'], true),
        ));
    }

    protected static function changesLabel(Activity $record): ?string
    {
        if ($record->event === 'deleted') {
            return 'Data dihapus';
        }

        $keys = static::changedKeys($record);

        if ($keys === []) {
            return $record->event === 'created' ? 'Data baru' : null;
        }

        $human = array_map(fn (string $key): string => str_replace('_', ' ', $key), $keys);

        return count($human) > 3
            ? implode(', ', array_slice($human, 0, 3)).' +'.(count($human) - 3)
            : implode(', ', $human);
    }

    protected static function changesTooltip(Activity $record): ?string
    {
        $keys = static::changedKeys($record);

        return $keys === [] ? null : implode(', ', array_map(
            fn (string $key): string => str_replace('_', ' ', $key),
            $keys,
        ));
    }
}
