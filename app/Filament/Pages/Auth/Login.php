<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use SensitiveParameter;

class Login extends BaseLogin
{
    /**
     * Panel ini hanya untuk admin. Roving dan auditor memakai halaman login
     * utama supaya tidak bingung saat ditolak.
     */
    public function getSubheading(): string|Htmlable|null
    {
        return new HtmlString(
            'Khusus admin. Roving dan auditor masuk lewat '
            .'<a class="underline" href="'.e(route('login')).'">halaman login utama</a>.'
        );
    }

    /**
     * The form field is still named `email` for compatibility with the base
     * page, but it accepts either an email address or a NIK.
     */
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('NIK atau Email')
            ->required()
            ->autocomplete('username')
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $identifier = trim((string) $data['email']);

        return [
            filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'nik' => $identifier,
            'password' => $data['password'],
        ];
    }
}
