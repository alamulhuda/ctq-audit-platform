<?php

namespace App\Filament\Resources\RqcInspections\Pages;

use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Services\RqcInspectionService;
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
        return app(RqcInspectionService::class)->create($data, auth()->user());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}
