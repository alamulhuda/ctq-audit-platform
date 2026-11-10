<?php

namespace App\Filament\Resources\RqcInspections\Pages;

use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Models\RqcInspection;
use App\Services\RqcInspectionService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class EditRqcInspection extends EditRecord
{
    protected static string $resource = RqcInspectionResource::class;

    public function getTitle(): string
    {
        return 'Koreksi Input RQC';
    }

    /**
     * Repeater `items` diisi dari snapshot sesi, bukan dari setup aktif,
     * supaya koreksi tidak mengubah arti riwayat.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var RqcInspection $inspection */
        $inspection = $this->getRecord()->load('items.defects');

        $data['items'] = $inspection->items
            ->mapWithKeys(fn ($item): array => [
                (string) Str::uuid() => [
                    'model_process_id' => $item->model_process_id,
                    'ctq_type_id' => $item->ctq_type_id,
                    'qty_check' => $item->qty_check,
                    'photo' => $item->photo,
                    'action_plan' => $item->action_plan,
                    'photo_action_plan' => $item->photo_action_plan,
                    'stop_line_duration' => $item->stop_line_duration,
                    'root_cause' => $item->root_cause,
                    'corrective' => $item->corrective,
                    'defects' => $item->defects
                        ->mapWithKeys(fn ($defect): array => [
                            (string) Str::uuid() => [
                                'process_defect_id' => $defect->process_defect_id,
                                'qty' => $defect->qty,
                            ],
                        ])
                        ->all(),
                ],
            ])
            ->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(RqcInspectionService::class)->update($record, $data, auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
