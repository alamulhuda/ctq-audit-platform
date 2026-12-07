<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreCtqDocumentAttachmentRequest extends FormRequest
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
            'label' => ['required', 'string', 'max:255'],
            'document_code' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'file' => [
                'required',
                'file',
                'max:20480',
                'mimes:jpg,jpeg,png,webp,gif,pdf,xlsx,xls,csv,doc,docx,ppt,pptx',
            ],
        ];
    }
}
