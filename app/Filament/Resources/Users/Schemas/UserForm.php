<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Identitas')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('nik')
                            ->label('NIK')
                            ->required()
                            ->maxLength(32)
                            ->unique(ignoreRecord: true),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('password')
                            ->label('Kata sandi')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText('Kosongkan saat mengedit bila kata sandi tidak diubah.'),
                    ]),
                Section::make('Akses')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('role')
                            ->label('Peran')
                            ->options(self::roleOptions())
                            ->required()
                            ->disabled(fn (?User $record): bool => self::isSelf($record))
                            ->helperText(fn (?User $record): ?string => self::isSelf($record)
                                ? 'Tidak bisa mengubah peran akun sendiri.'
                                : null),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->disabled(fn (?User $record): bool => self::isSelf($record))
                            ->helperText(fn (?User $record): ?string => self::isSelf($record)
                                ? 'Tidak bisa menonaktifkan akun sendiri.'
                                : 'Nonaktif menyimpan riwayat, tetapi user tidak bisa login.'),
                    ]),
            ]);
    }

    /**
     * @return array<string, string>
     */
    public static function roleOptions(): array
    {
        return collect(UserRole::cases())
            ->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])
            ->all();
    }

    private static function isSelf(?User $record): bool
    {
        return $record !== null && $record->is(auth()->user());
    }
}
