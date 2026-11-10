<?php

namespace App\Filament\Resources\Settings\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class SettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas parameter')
                    ->icon(Heroicon::OutlinedKey)
                    ->description('Key dipakai kode aplikasi, bukan untuk ditampilkan ke pengguna.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('key')
                            ->label('Key')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->disabledOn('edit')
                            ->dehydrated()
                            ->prefixIcon(Heroicon::OutlinedKey)
                            ->helperText('Contoh: rqc_sample_size. Key tidak bisa diubah setelah disimpan.'),
                    ]),
                Section::make('Nilai parameter')
                    ->icon(Heroicon::OutlinedCodeBracket)
                    ->description('Simpan angka, teks, daftar, atau objek dalam format JSON.')
                    ->schema([
                        Textarea::make('value')
                            ->label('Nilai (JSON)')
                            ->rows(14)
                            ->required()
                            ->rules(['json'])
                            ->validationMessages([
                                'json' => 'Nilai harus JSON yang valid.',
                            ])
                            ->extraInputAttributes([
                                'class' => 'font-mono text-sm leading-6',
                                'spellcheck' => 'false',
                            ])
                            ->helperText('Contoh: 20, "teks", [1, 2, 3], atau {"kunci": "nilai"}.')
                            ->formatStateUsing(
                                fn (mixed $state): string => is_array($state)
                                    ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                                    : (string) $state,
                            )
                            ->dehydrateStateUsing(
                                fn (?string $state): mixed => blank($state) ? null : json_decode($state, true),
                            ),
                    ]),
            ]);
    }
}
