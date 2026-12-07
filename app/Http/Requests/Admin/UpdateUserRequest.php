<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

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
            'can_access_dashboard' => ['boolean'],
            'can_access_documents' => ['boolean'],
            'model_ids' => ['array'],
            'model_ids.*' => ['integer', Rule::exists('models', 'id')],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('role') === UserRole::Auditor->value) {
                    $dash = filter_var($this->input('can_access_dashboard', true), FILTER_VALIDATE_BOOLEAN);
                    $docs = filter_var($this->input('can_access_documents', true), FILTER_VALIDATE_BOOLEAN);

                    if (! $dash && ! $docs) {
                        $validator->errors()->add(
                            'can_access_dashboard',
                            'Auditor wajib memiliki minimal satu akses modul (CTQ Dashboard atau CTQ Document).'
                        );
                    }
                }
            },
        ];
    }
}
