<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Models\Article;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class PurchaseOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas PO')
                    ->description('Nomor PO bersifat alfanumerik dan dipakai untuk mencocokkan data impor TQC.')
                    ->icon(Heroicon::OutlinedTruck)
                    ->columns(2)
                    ->components([
                        TextInput::make('po_number')
                            ->label('Nomor PO')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : trim($state))
                            ->helperText('Contoh 902069753 atau MTF-0046039874.'),
                        Select::make('model_id')
                            ->label('Model')
                            ->relationship('model', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('article_id', null)),
                        Select::make('article_id')
                            ->label('Artikel')
                            ->options(function (Get $get, Select $component): array {
                                $modelId = $get('model_id');
                                $currentId = $component->getRecord()?->article_id;

                                return Article::query()
                                    ->when(
                                        $modelId,
                                        fn (Builder $query, int $id) => $query->where(function (Builder $query) use ($id, $currentId): void {
                                            $query->whereHas(
                                                'models',
                                                fn (Builder $query) => $query->whereKey($id),
                                            );

                                            if ($currentId) {
                                                $query->orWhereKey($currentId);
                                            }
                                        }),
                                        fn (Builder $query) => $query->whereRaw('1 = 0'),
                                    )
                                    ->orderBy('code')
                                    ->get()
                                    ->mapWithKeys(fn (Article $article): array => [
                                        $article->getKey() => $article->label(),
                                    ])
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->helperText('Pilih artikel yang sudah dipetakan ke model ini. Tambah artikel dari form Model.'),
                        TextInput::make('pwi_no')
                            ->label('PWI No')
                            ->maxLength(255),
                        TextInput::make('qty_order')
                            ->label('Qty order')
                            ->numeric()
                            ->integer()
                            ->minValue(0),
                    ]),
                Section::make('Detail produk')
                    ->description('Informasi pendukung dari order. Tidak dipakai untuk penghitungan pass rate.')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->columns(2)
                    ->components([
                        TextInput::make('destination')
                            ->label('Destination')
                            ->maxLength(255),
                    ]),
            ]);
    }
}
