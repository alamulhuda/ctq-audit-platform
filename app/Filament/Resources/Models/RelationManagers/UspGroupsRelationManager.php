<?php

namespace App\Filament\Resources\Models\RelationManagers;

use App\Filament\Resources\UspGroups\Schemas\UspGroupForm;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Grup USP untuk halaman Defect CTQ. Satu proses hanya boleh berada di satu
 * grup; defect TQC dipetakan manual karena TQC tidak punya dimensi proses.
 */
class UspGroupsRelationManager extends RelationManager
{
    protected static string $relationship = 'uspGroups';

    protected static ?string $title = 'USP';

    public function form(Schema $schema): Schema
    {
        return UspGroupForm::configure($schema, $this->getOwnerRecord());
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->label('Grup USP')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('processes.name')
                    ->label('Proses')
                    ->badge()
                    ->separator(', ')
                    ->limitList(4)
                    ->placeholder('Belum ada proses'),
                TextColumn::make('tqc_defects_count')
                    ->label('Defect TQC')
                    ->counts('tqcDefects')
                    ->alignCenter(),
                TextColumn::make('sort_order')
                    ->label('Urutan')
                    ->sortable()
                    ->alignCenter(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->alignCenter(),
            ])
            ->headerActions([
                CreateAction::make()->label('Tambah grup USP'),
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
}
