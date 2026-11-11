<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Tables\UsersTable;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (): bool => UsersTable::deleteBlockReason($this->getRecord()) !== null)
                ->tooltip(fn (): ?string => UsersTable::deleteBlockReason($this->getRecord())),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * Kunci server-side: akun sendiri tidak bisa menurunkan peran atau
     * menonaktifkan diri walau state form dimanipulasi.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->getRecord()->is(auth()->user())) {
            unset($data['role'], $data['is_active']);
        }

        return $data;
    }
}
