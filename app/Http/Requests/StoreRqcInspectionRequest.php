<?php

namespace App\Http\Requests;

use App\Models\RqcInspection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRqcInspectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isRoving();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'inspected_date' => ['required', 'date'],
            'checking_time' => ['required', 'string', Rule::in(array_keys(RqcInspection::checkingTimeOptions()))],
            'cell_id' => ['required', 'integer', 'exists:cells,id'],
            'area_ids' => ['required', 'array', 'min:1'],
            'area_ids.*' => ['integer', 'distinct', 'exists:areas,id'],
            'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'],
            'note' => ['nullable', 'string', 'max:1000'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.model_process_id' => ['required', 'integer', 'distinct', 'exists:model_processes,id'],
            'items.*.defects' => ['array'],
            'items.*.defects.*.process_defect_id' => ['required', 'integer', 'exists:process_defects,id'],
            'items.*.defects.*.qty' => ['required', 'integer', 'min:0', 'max:1000'],
            'items.*.defects.*.photo' => ['nullable', 'image', 'max:8192'],
            'items.*.defects.*.photo_removed' => ['nullable', 'boolean'],
            'items.*.defects.*.photo_action_plan' => ['nullable', 'image', 'max:8192'],
            'items.*.defects.*.photo_action_plan_removed' => ['nullable', 'boolean'],
            'items.*.defects.*.action_plan' => ['nullable', 'string', 'max:1000'],
            'items.*.defects.*.stop_line_duration' => ['nullable', 'string', 'max:100'],
            'items.*.defects.*.root_cause' => ['nullable', 'string', 'max:1000'],
            'items.*.defects.*.corrective' => ['nullable', 'string', 'max:1000'],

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
            'inspected_date.required' => 'Tanggal pengecekan wajib diisi.',
            'checking_time.required' => 'Waktu pengecekan wajib dipilih.',
            'cell_id.required' => 'Cell wajib dipilih.',
            'area_ids.required' => 'Pilih minimal satu area.',
            'area_ids.min' => 'Pilih minimal satu area.',
            'area_ids.*.distinct' => 'Area tidak boleh dipilih dua kali.',
            'purchase_order_id.required' => 'PO wajib dipilih.',
            'items.required' => 'Tidak ada proses yang diisi.',
            'items.*.defects.*.qty.max' => 'Qty defect tidak masuk akal.',
            'items.*.photo.max' => 'Foto terlalu besar. Coba ambil ulang.',
            'items.*.photo_action_plan.max' => 'Foto terlalu besar. Coba ambil ulang.',
            'items.*.defects.*.photo.max' => 'Foto terlalu besar. Coba ambil ulang.',
            'items.*.defects.*.photo_action_plan.max' => 'Foto terlalu besar. Coba ambil ulang.',
        ];
    }
}
