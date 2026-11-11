<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * Daftar pengguna ringkas di dashboard, berdampingan dengan aktivitas
 * terakhir. Klik baris untuk membuka form pengguna.
 */
class UsersOverview extends TableWidget
{
    protected static ?int $sort = 7;

    protected ?string $pollingInterval = '60s';

    public function table(Table $table): Table
    {
        $active = User::query()->where('is_active', true)->count();
        $total = User::query()->count();

        return $table
            ->heading(new HtmlString(e('Pengguna').' '.Blade::render(
                '<x-filament::badge :color="$color">{{ $text }}</x-filament::badge>',
                [
                    'color' => $active === $total && $total > 0 ? 'success' : 'warning',
                    'text' => $active.' / '.$total.' aktif',
                ],
            )))
            ->description('Klik baris untuk mengubah pengguna.')
            ->defaultSort('name')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (User $record): string => UserResource::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->description(fn (User $record): ?string => $record->nik)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role')
                    ->label('Peran')
                    ->badge()
                    ->formatStateUsing(fn (UserRole $state): string => $state->label())
                    ->color(fn (UserRole $state): string => match ($state) {
                        UserRole::Admin => 'primary',
                        UserRole::Roving => 'success',
                        UserRole::Auditor => 'warning',
                    })
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->alignCenter(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ]);
    }

    protected function getTableQuery(): Builder
    {
        return User::query();
    }
}
