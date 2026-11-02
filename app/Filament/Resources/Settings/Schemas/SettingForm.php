<?php

namespace App\Filament\Resources\Settings\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class SettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('key')
                    ->label('Key')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit')
                    ->dehydrated(),
                Textarea::make('value')
                    ->label('Nilai (JSON)')
                    ->rows(10)
                    ->required()
                    ->rules(['json'])
                    ->formatStateUsing(
                        fn (mixed $state): string => is_array($state)
                            ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                            : (string) $state,
                    )
                    ->dehydrateStateUsing(
                        fn (?string $state): mixed => blank($state) ? null : json_decode($state, true),
                    ),
            ]);
    }
}
