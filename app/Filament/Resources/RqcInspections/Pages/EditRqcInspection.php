<?php

namespace App\Filament\Resources\RqcInspections\Pages;

use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Models\RqcInspection;
use App\Models\RqcItem;
use App\Models\RqcItemDefect;
use App\Services\RqcInspectionService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRqcInspection extends EditRecord
{
    protected static string $resource = RqcInspectionResource::class;

    public function getTitle(): string
    {
        return 'Koreksi Input RQC';
    }

    /**
     * @return array<int, DeleteAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Hapus input RQC')
                ->requiresConfirmation()
                ->modalHeading('Hapus input RQC')
                ->modalDescription('Item proses, defect, dan area sesi ikut terhapus. Tindakan ini tidak dapat dibatalkan.')
                ->successNotificationTitle('Input RQC dihapus')
                ->color('danger'),
        ];
    }

    /**
     * Repeater `items` diisi dari snapshot sesi, ditambah defect aktif dari
     * setup proses supaya admin bisa menambahkan defect yang semula nol.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var RqcInspection $inspection */
        $inspection = $this->getRecord()->load(['items.process.defects', 'items.defects', 'areas:id,name']);

        $data['area_ids'] = $inspection->areas->pluck('id')->all();
        $data['items'] = $inspection->items
            ->mapWithKeys(fn ($item): array => [
                (int) $item->model_process_id => [
                    'model_process_id' => $item->model_process_id,
                    'ctq_type_id' => $item->ctq_type_id,
                    'qty_check' => $item->qty_check,
                    'defects' => $this->defectState($item),
                ],
            ])
            ->all();

        return $data;
    }

    /**
     * Gabungkan defect aktif dari setup proses dengan defect yang sudah
     * tercatat pada sesi, supaya keduanya tetap bisa dikoreksi.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function defectState(RqcItem $item): array
    {
        $existing = $item->defects->keyBy('process_defect_id');
        $setup = $item->process?->defects ?? collect();

        $defects = $setup
            ->filter(fn ($defect): bool => $defect->is_active || $existing->has($defect->getKey()))
            ->mapWithKeys(fn ($defect): array => [
                (int) $defect->getKey() => $this->defectPayload(
                    (int) $defect->getKey(),
                    $existing->get($defect->getKey()),
                ),
            ])
            ->all();

        foreach ($existing as $defect) {
            $defectId = (int) $defect->process_defect_id;

            if (! array_key_exists($defectId, $defects)) {
                $defects[$defectId] = $this->defectPayload($defectId, $defect);
            }
        }

        return $defects;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defectPayload(int $processDefectId, ?RqcItemDefect $defect = null): array
    {
        return [
            'process_defect_id' => $processDefectId,
            'qty' => (int) ($defect?->qty ?? 0),
            'photo' => $defect?->photo,
            'action_plan' => $defect?->action_plan,
            'photo_action_plan' => $defect?->photo_action_plan,
            'stop_line_duration' => $defect?->stop_line_duration,
            'root_cause' => $defect?->root_cause,
            'corrective' => $defect?->corrective,
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Form Filament selalu memuat seluruh baris proses, jadi baris yang
        // dihapus admin boleh ikut dihapus dari sesi.
        $data['sync_items'] = true;

        return app(RqcInspectionService::class)->update($record, $data, auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
