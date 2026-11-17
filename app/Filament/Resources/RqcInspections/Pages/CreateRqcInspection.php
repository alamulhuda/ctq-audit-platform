<?php

namespace App\Filament\Resources\RqcInspections\Pages;

use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Models\RqcInspection;
use App\Services\RqcInspectionService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRqcInspection extends CreateRecord
{
    protected static string $resource = RqcInspectionResource::class;

    public function getTitle(): string
    {
        return 'Input RQC';
    }

    protected function handleRecordCreation(array $data): Model
    {
        $service = app(RqcInspectionService::class);
        $inspection = $service->create($data, auth()->user());

        if ($inspection instanceof RqcInspection) {
            $this->warnWhenOverTarget($service, $inspection);
        }

        return $inspection;
    }

    private function warnWhenOverTarget(RqcInspectionService $service, RqcInspection $inspection): void
    {
        $warning = $service->overflowWarning($inspection);

        if (! $warning) {
            return;
        }

        Notification::make()
            ->warning()
            ->title('Target harian terlampaui')
            ->body($warning)
            ->send();
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
