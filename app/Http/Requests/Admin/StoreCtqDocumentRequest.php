<?php

namespace App\Http\Requests\Admin;

use App\Models\CtqDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCtqDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canManageDocuments();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'model_id' => [
                'required',
                'integer',
                Rule::exists('models', 'id'),
                Rule::unique('ctq_documents', 'model_id'),
            ],
            'development_season' => ['nullable', 'string', 'max:100'],
            'audit_reference_id' => ['nullable', 'string', 'max:100'],
            'standard_code' => ['nullable', 'string', 'max:120'],
            'audit_gate' => ['nullable', 'string', 'max:120'],
            'overall_status' => ['required', Rule::in([
                CtqDocument::STATUS_DRAFT,
                CtqDocument::STATUS_PASSED,
                CtqDocument::STATUS_FAILED,
            ])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'model_id.unique' => 'Model ini sudah memiliki CTQ Document.',
        ];
    }
}
