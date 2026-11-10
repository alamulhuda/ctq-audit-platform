<?php

namespace App\Filament\Resources\Settings\Tables;

use App\Models\Setting;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class SettingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('key')
            ->striped()
            ->searchPlaceholder('Cari key parameter...')
            ->emptyStateIcon(Heroicon::OutlinedCog6Tooth)
            ->emptyStateHeading('Belum ada parameter')
            ->emptyStateDescription('Tambahkan parameter sistem untuk mengatur nilai bawaan aplikasi.')
            ->columns([
                TextColumn::make('key')
                    ->label('Key')
                    ->icon(Heroicon::OutlinedKey)
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Key disalin')
                    ->weight('medium'),
                TextColumn::make('value_type')
                    ->label('Tipe')
                    ->badge()
                    ->state(fn (Setting $record): string => self::valueType($record->value))
                    ->color(fn (string $state): string => match ($state) {
                        'Array' => 'info',
                        'Objek' => 'warning',
                        'Boolean' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('value')
                    ->label('Nilai')
                    ->formatStateUsing(fn (mixed $state): string => self::valueText($state))
                    ->limit(80)
                    ->tooltip(fn (Setting $record): string => Str::limit(self::valueText($record->value), 500))
                    ->wrap(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Ubah')
                    ->icon(Heroicon::OutlinedPencilSquare),
                DeleteAction::make()
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Hapus terpilih'),
                ]),
            ]);
    }

    private static function valueType(mixed $value): string
    {
        return match (true) {
            is_array($value) => array_is_list($value) ? 'Array' : 'Objek',
            is_bool($value) => 'Boolean',
            is_int($value), is_float($value) => 'Angka',
            is_null($value) => 'Null',
            default => 'Teks',
        };
    }

    private static function valueText(mixed $value): string
    {
        if (is_array($value)) {
            return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_null($value)) {
            return 'null';
        }

        return (string) $value;
    }
}
