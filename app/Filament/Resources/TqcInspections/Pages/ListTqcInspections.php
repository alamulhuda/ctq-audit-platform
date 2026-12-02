<?php

namespace App\Filament\Resources\TqcInspections\Pages;

use App\Filament\Resources\TqcInspections\TqcInspectionResource;
use App\Models\Cell;
use App\Models\PurchaseOrder;
use App\Models\TqcDefect;
use App\Models\TqcInspection;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ListTqcInspections extends ListRecords
{
    protected static string $resource = TqcInspectionResource::class;

    protected static ?string $title = 'Data TQC';

    public function getSubheading(): ?string
    {
        return 'Satu baris = satu defect. Pakai Tambah defect untuk input manual; asal baris (Impor/Manual) terlihat di tab Defect TQC pada Kalender Produksi TQC.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createDefect')
                ->label('Tambah defect')
                ->icon(Heroicon::OutlinedPlus)
                ->modalWidth('4xl')
                ->modalDescription('Pemeriksaan dibuat otomatis bila kombinasi tanggal, jam, cell, PO, artikel, dan seq belum ada.')
                ->form([
                    Section::make('Pemeriksaan')
                        ->columns(3)
                        ->schema([
                            DatePicker::make('inspected_date')
                                ->label('Tanggal')
                                ->default(now())
                                ->required(),
                            TextInput::make('time_start')
                                ->label('Jam (kode ERP)')
                                ->helperText('Contoh A008 = 08:00.')
                                ->default('00:00:00')
                                ->maxLength(8)
                                ->required(),
                            Select::make('cell_id')
                                ->label('Cell')
                                ->options(fn (): array => Cell::query()->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()
                                ->required(),
                            Select::make('purchase_order_id')
                                ->label('PO')
                                ->options(fn (): array => PurchaseOrder::query()
                                    ->with('model:id,name')
                                    ->orderBy('po_number')
                                    ->get()
                                    ->mapWithKeys(fn (PurchaseOrder $order): array => [
                                        $order->getKey() => $order->po_number.' · '.($order->model?->name ?? '-'),
                                    ])
                                    ->all())
                                ->searchable()
                                ->required(),
                            TextInput::make('seq')
                                ->label('Seq')
                                ->integer()
                                ->minValue(0)
                                ->default(0)
                                ->required(),
                            TextInput::make('category')
                                ->label('Kategori')
                                ->maxLength(255),
                        ]),
                    Section::make('Defect')
                        ->columns(3)
                        ->schema([
                            TextInput::make('defect_name')
                                ->label('Nama defect')
                                ->maxLength(255)
                                ->required(),
                            TextInput::make('defect_code')
                                ->label('Kode defect')
                                ->maxLength(255),
                            TextInput::make('qty')
                                ->label('Qty defect')
                                ->integer()
                                ->minValue(1)
                                ->required(),
                        ]),
                ])
                ->action(function (array $data): void {
                    $created = DB::transaction(function () use ($data): bool {
                        $articleId = PurchaseOrder::query()
                            ->whereKey($data['purchase_order_id'])
                            ->value('article_id');

                        $inspection = TqcInspection::query()->firstOrCreate(
                            [
                                'inspected_date' => $data['inspected_date'],
                                'time_start' => $data['time_start'],
                                'cell_id' => $data['cell_id'],
                                'purchase_order_id' => $data['purchase_order_id'],
                                'article_id' => $articleId,
                                'seq' => $data['seq'],
                            ],
                            [
                                'tqc_import_id' => null,
                                'category' => $data['category'] ?? null,
                            ],
                        );

                        $defect = $inspection->defects()
                            ->where('defect_name', $data['defect_name'])
                            ->first();

                        if ($defect !== null) {
                            $defect->update(['qty' => (int) $defect->qty + (int) $data['qty']]);

                            return false;
                        }

                        $inspection->defects()->create([
                            'defect_name' => $data['defect_name'],
                            'defect_code' => $data['defect_code'] ?? null,
                            'qty' => (int) $data['qty'],
                            'origin' => TqcDefect::ORIGIN_MANUAL,
                        ]);

                        return true;
                    });

                    Notification::make()
                        ->title($created ? 'Defect manual ditambahkan' : 'Qty defect ditambahkan ke baris yang sudah ada')
                        ->success()
                        ->send();
                }),
        ];
    }
}
