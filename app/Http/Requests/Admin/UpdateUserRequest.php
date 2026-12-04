<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'nik' => ['nullable', 'string', 'max:50', Rule::unique('users', 'nik')->ignore($target->getKey())],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->getKey())],
            'password' => ['nullable', 'string', Password::min(6)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'is_active' => ['boolean'],
            'model_ids' => ['array'],
            'model_ids.*' => ['integer', Rule::exists('models', 'id')],
        ];
    }
}
