<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRovingRqcInspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isRoving();
    }

    /**
     * Roving hanya boleh mengoreksi item: qty defect, foto, dan tindakan.
     * Header sesi (tanggal, waktu, cell, area, PO) tetap terkunci.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.model_process_id' => ['required', 'integer', 'exists:model_processes,id'],
            'items.*.defects' => ['array'],
            'items.*.defects.*.process_defect_id' => ['required', 'integer', 'exists:process_defects,id'],
            'items.*.defects.*.qty' => ['required', 'integer', 'min:0', 'max:1000'],

            'items.*.photo' => ['nullable', 'image', 'max:8192'],
            'items.*.photo_action_plan' => ['nullable', 'image', 'max:8192'],
            'items.*.action_plan' => ['nullable', 'string', 'max:1000'],
            'items.*.stop_line_duration' => ['nullable', 'string', 'max:100'],
            'items.*.root_cause' => ['nullable', 'string', 'max:1000'],
            'items.*.corrective' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Tidak ada proses yang diisi.',
            'items.*.defects.*.qty.max' => 'Qty defect tidak masuk akal.',
            'items.*.photo.max' => 'Foto terlalu besar. Coba ambil ulang.',
            'items.*.photo_action_plan.max' => 'Foto terlalu besar. Coba ambil ulang.',
        ];
    }
}
