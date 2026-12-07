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
        $fileRule = [
            'file',
            'max:20480',
            'mimes:jpg,jpeg,png,webp,gif,pdf,xlsx,xls,csv,doc,docx,ppt,pptx',
        ];

        return [
            'label' => ['required', 'string', 'max:255'],
            'document_code' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'file' => ['required_without:files', ...$fileRule],
            'files' => ['required_without:file', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', ...$fileRule],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required_without' => 'Pilih minimal satu file untuk diunggah.',
            'files.required_without' => 'Pilih minimal satu file untuk diunggah.',
            'files.max' => 'Maksimal 20 file dalam sekali unggah.',
        ];
    }
}
