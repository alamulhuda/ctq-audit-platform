<?php

namespace App\Filament\Resources\Models\Tables;

use App\Models\Model;
use App\Services\ModelSetupService;
use App\Support\MasterDeletion;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ModelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                ImageColumn::make('photo_path')
                    ->label('Foto')
                    ->disk('public')
                    ->height(36)
                    ->width(56),
                TextColumn::make('name')
                    ->label('Nama model')
                    ->size(TextSize::Medium)
                    ->weight(FontWeight::Bold)
                    ->icon('heroicon-o-cube')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->alignCenter(),
                TextColumn::make('purchase_orders_count')
                    ->label('PO')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'primary' : 'gray')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->counts('purchaseOrders')
                    ->alignCenter(),
                TextColumn::make('processes_count')
                    ->label('Jumlah proses')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->counts('processes')
                    ->alignCenter(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status aktif'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('duplicateSetup')
                    ->label('Duplikat setup')
                    ->icon(Heroicon::OutlinedDocumentDuplicate)
                    ->modalHeading(fn (Model $record): string => 'Duplikat setup '.$record->name)
                    ->modalDescription('Proses dan defect disalin ke model tujuan. Proses dengan area + nama yang sama dilewati; setup model tujuan tidak dihapus.')
                    ->modalSubmitActionLabel('Salin setup')
                    ->form([
                        Select::make('target_model_id')
                            ->label('Model tujuan')
                            ->options(fn (Model $record): array => Model::query()
                                ->whereKeyNot($record->getKey())
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (Model $record, array $data): void {
                        $target = Model::query()->findOrFail($data['target_model_id']);
                        $result = app(ModelSetupService::class)->duplicate($record, $target);

                        Notification::make()
                            ->title('Setup disalin ke '.$target->name)
                            ->body($result['processes_created'].' proses dan '.$result['defects_created'].' defect ditambahkan. '.$result['processes_skipped'].' proses dan '.$result['defects_skipped'].' defect dilewati.')
                            ->success()
                            ->send();
                    }),
                DeleteAction::make()
                    ->disabled(fn (Model $record): bool => ! MasterDeletion::allowed($record))
                    ->tooltip(fn (Model $record): ?string => MasterDeletion::reason($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activate')
                        ->label('Aktifkan')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->action(fn ($records) => $records->each->update(['is_active' => true]))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivate')
                        ->label('Nonaktifkan')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->action(fn ($records) => $records->each->update(['is_active' => false]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
