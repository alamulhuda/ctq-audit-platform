<?php

namespace App\Http\Requests\Admin;

use App\Models\CtqDocumentPoint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCtqDocumentPointRequest extends FormRequest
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
            'point_number' => ['required', 'integer', 'min:1', 'max:999'],
            'title' => ['required', 'string', 'max:255'],
            'criteria' => ['nullable', 'string', 'max:5000'],
            'result' => ['required', Rule::in([
                CtqDocumentPoint::RESULT_YES,
                CtqDocumentPoint::RESULT_NO,
                CtqDocumentPoint::RESULT_NA,
            ])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
