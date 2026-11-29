<?php

namespace App\Filament\Resources\Models\RelationManagers;

use App\Models\Cell;
use App\Models\ModelCell;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\Unique;

/**
 * Cell yang ditampilkan pada filter dashboard model ini. Cell yang
 * dinonaktifkan tetap menyimpan riwayat, hanya disembunyikan dari filter.
 */
class CellsRelationManager extends RelationManager
{
    protected static string $relationship = 'cellAssignments';

    protected static ?string $title = 'Cell';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('cell_id')
                    ->label('Cell')
                    ->options(fn (): array => Cell::query()
                        ->orderBy('factory')
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (Cell $cell): array => [
                            $cell->id => "{$cell->factory} · {$cell->name}",
                        ])
                        ->all())
                    ->searchable()
                    ->required()
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule
                            ->where('model_id', $this->getOwnerRecord()->getKey()),
                    ),
                Toggle::make('is_active')
                    ->label('Tampil di filter dashboard')
                    ->helperText('Nonaktifkan untuk menyembunyikan cell ini dari filter Factory/Cell model ini.')
                    ->default(true),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('cell.factory')
                    ->label('Factory')
                    ->sortable(),
                TextColumn::make('cell.name')
                    ->label('Cell')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Tampil di dashboard')
                    ->boolean()
                    ->alignCenter(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status tampil'),
            ])
            ->headerActions([
                CreateAction::make()->label('Tambah cell'),
            ])
            ->recordActions([
                Action::make('visibility')
                    ->label(fn (ModelCell $record): string => $record->is_active ? 'Sembunyikan' : 'Tampilkan')
                    ->icon(fn (ModelCell $record): Heroicon => $record->is_active
                        ? Heroicon::OutlinedEyeSlash
                        : Heroicon::OutlinedEye)
                    ->action(function (ModelCell $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Cell ditampilkan di dashboard' : 'Cell disembunyikan dari dashboard')
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('show')
                        ->label('Tampilkan')
                        ->icon(Heroicon::OutlinedEye)
                        ->action(fn (Collection $records) => $records->each->update(['is_active' => true]))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('hide')
                        ->label('Sembunyikan')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->action(fn (Collection $records) => $records->each->update(['is_active' => false]))
                        ->deselectRecordsAfterCompletion(),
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
