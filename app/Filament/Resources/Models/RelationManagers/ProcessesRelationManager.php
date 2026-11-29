<?php

namespace App\Filament\Resources\Models\RelationManagers;

use App\Filament\Resources\ModelProcesses\ModelProcessResource;
use App\Models\ModelProcess;
use App\Support\MasterDeletion;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * Setup proses milik satu model, supaya admin tidak berpindah halaman.
 *
 * Defect tetap diatur di halaman edit proses karena relasinya satu tingkat
 * di bawah proses.
 */
class ProcessesRelationManager extends RelationManager
{
    protected static string $relationship = 'processes';

    protected static ?string $title = 'Proses';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('area_id')
                    ->label('Area')
                    ->relationship('area', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('name')
                    ->label('Nama proses')
                    ->required()
                    ->maxLength(255)
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                            ->where('model_id', $this->getOwnerRecord()->getKey())
                            ->where('area_id', $get('area_id')),
                    ),
                Select::make('ctq_type_id')
                    ->label('Tipe CTQ')
                    ->relationship('ctqType', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('qty_check_default')
                    ->label('Qty check per proses')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(20)
                    ->required()
                    ->helperText('Sampel RQC per proses mengikuti nilai ini (bawaan 20 pcs).'),
                TextInput::make('sort_order')
                    ->label('Urutan')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
                Toggle::make('is_usp')
                    ->label('USP')
                    ->helperText('Aktifkan bila proses ini unique selling point')
                    ->default(false),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true)
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('sort_order')
            ->checkIfRecordIsSelectableUsing(
                fn (Model $record): bool => MasterDeletion::allowed($record),
            )
            ->columns([
                TextColumn::make('area.name')
                    ->label('Area')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama proses')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('ctqType.name')
                    ->label('Tipe CTQ')
                    ->toggleable(),
                TextColumn::make('qty_check_default')
                    ->label('Qty check')
                    ->alignCenter(),
                IconColumn::make('is_usp')
                    ->label('USP')
                    ->boolean()
                    ->alignCenter(),
                TextColumn::make('sort_order')
                    ->label('Urutan')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('defects_count')
                    ->label('Defect')
                    ->counts('defects')
                    ->alignCenter(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('area_id')
                    ->label('Area')
                    ->relationship('area', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_active')
                    ->label('Status aktif'),
                TernaryFilter::make('is_usp')
                    ->label('USP'),
            ])
            ->headerActions([
                Action::make('areaStatus')
                    ->label('Status per area')
                    ->icon(Heroicon::OutlinedRectangleGroup)
                    ->modalHeading('Aktif/nonaktif semua proses per area')
                    ->modalDescription('Menonaktifkan area menghilangkannya dari input RQC dan dashboard model ini tanpa menghapus riwayat.')
                    ->schema([
                        Select::make('area_id')
                            ->label('Area')
                            ->options(fn (): array => $this->getOwnerRecord()
                                ->processes()
                                ->with('area:id,name')
                                ->get()
                                ->pluck('area.name', 'area_id')
                                ->filter()
                                ->unique()
                                ->sort()
                                ->all())
                            ->required(),
                        Select::make('is_active')
                            ->label('Status proses di area ini')
                            ->options([1 => 'Aktif', 0 => 'Nonaktif'])
                            ->default(0)
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $this->getOwnerRecord()
                            ->processes()
                            ->where('area_id', $data['area_id'])
                            ->get()
                            ->each(fn (ModelProcess $process) => $process->update([
                                'is_active' => (bool) $data['is_active'],
                            ]));

                        Notification::make()
                            ->title((bool) $data['is_active'] ? 'Semua proses area diaktifkan' : 'Semua proses area dinonaktifkan')
                            ->success()
                            ->send();
                    }),
                CreateAction::make()->label('Tambah proses'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('defects')
                    ->label('Defect')
                    ->icon(Heroicon::OutlinedBugAnt)
                    ->url(fn (ModelProcess $record): string => ModelProcessResource::getUrl('edit', ['record' => $record])),
                DeleteAction::make()
                    ->disabled(fn (Model $record): bool => ! MasterDeletion::allowed($record))
                    ->tooltip(fn (Model $record): ?string => MasterDeletion::reason($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords(fn (Model $record): bool => MasterDeletion::allowed($record)),
                ]),
            ]);
    }

    protected function canCreate(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    protected function canEdit(Model $record): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    protected function canDelete(Model $record): bool
    {
        return (bool) auth()->user()?->isAdmin() && MasterDeletion::allowed($record);
    }

    protected function canDeleteAny(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }
}
