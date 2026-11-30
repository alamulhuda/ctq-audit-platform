<?php

namespace App\Filament\Resources\TqcInspections\RelationManagers;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * Defect milik satu pemeriksaan TQC, bisa dikoreksi admin tanpa unggah ulang.
 */
class DefectsRelationManager extends RelationManager
{
    protected static string $relationship = 'defects';

    protected static ?string $title = 'Defect TQC';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('defect_name')
                    ->label('Nama defect')
                    ->required()
                    ->maxLength(255)
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                            ->where('tqc_inspection_id', $this->getOwnerRecord()->getKey())
                            ->where('type', (string) ($get('type') ?? '')),
                    ),
                TextInput::make('defect_code')
                    ->label('Kode defect')
                    ->maxLength(255),
                TextInput::make('type')
                    ->label('Tipe')
                    ->default('')
                    ->maxLength(255)
                    ->dehydrateStateUsing(fn (?string $state): string => (string) $state),
                Select::make('ctq_type_id')
                    ->label('Tipe CTQ')
                    ->relationship('ctqType', 'name')
                    ->searchable()
                    ->preload(),
                TextInput::make('qty')
                    ->label('Qty defect')
                    ->integer()
                    ->minValue(1)
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('defect_name')
            ->defaultSort('id')
            ->columns([
                TextColumn::make('defect_name')
                    ->label('Nama defect')
                    ->searchable(),
                TextColumn::make('defect_code')
                    ->label('Kode')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('type')
                    ->label('Tipe')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('ctqType.name')
                    ->label('Tipe CTQ')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('qty')
                    ->label('Qty')
                    ->alignCenter(),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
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
        return (bool) auth()->user()?->isAdmin();
    }

    protected function canDeleteAny(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }
}
