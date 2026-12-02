<?php

namespace App\Filament\Resources\Models\Schemas;

use App\Models\Article;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ModelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas model')
                    ->description('Nama model dipakai di picker RQC, impor TQC, dan dashboard.')
                    ->icon(Heroicon::OutlinedCube)
                    ->components([
                        TextInput::make('name')
                            ->label('Nama model')
                            ->placeholder('Nama model')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                    ]),
                Section::make('Foto')
                    ->description('Ditampilkan di dashboard Vue: pemilih model dan header dashboard.')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->components([
                        FileUpload::make('photo_path')
                            ->label('Foto model')
                            ->image()
                            ->disk('public')
                            ->directory('model-images')
                            ->visibility('public')
                            ->maxSize(4096),
                    ]),
                Section::make('Artikel')
                    ->description('Satu model boleh punya beberapa artikel. Kode artikel dipakai impor TQC untuk menentukan model, bukan nama model di file ERP.')
                    ->icon(Heroicon::OutlinedTag)
                    ->components([
                        Select::make('articles')
                            ->label('Artikel model')
                            ->relationship(
                                'articles',
                                'code',
                                modifyQueryUsing: function (Builder $query, Select $component): Builder {
                                    $modelId = $component->getRecord()?->getKey();

                                    return $query
                                        ->where(function (Builder $query) use ($modelId): void {
                                            $query->whereDoesntHave('models');

                                            if ($modelId) {
                                                $query->orWhereHas(
                                                    'models',
                                                    fn (Builder $query) => $query->where('models.id', $modelId),
                                                );
                                            }
                                        })
                                        ->orderBy('code');
                                },
                            )
                            ->getOptionLabelFromRecordUsing(fn (Article $record): string => $record->label())
                            ->createOptionForm([
                                TextInput::make('code')
                                    ->label('Kode artikel')
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true),
                                TextInput::make('name')
                                    ->label('Nama/keterangan')
                                    ->maxLength(255),
                            ])
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->helperText('Bisa pilih satu atau beberapa artikel. Artikel yang sudah dipakai model lain tidak muncul di sini.'),
                    ]),
                Section::make('Status')
                    ->description('Model nonaktif tetap menyimpan riwayat, tapi hilang dari pilihan model roving, form input, dan tab riwayat RQC.')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->components([
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->required(),
                    ]),
            ]);
    }
}
