<?php

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Resources\Articles\ArticleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['model_id'] = $this->record->models()->value('models.id');

        return $data;
    }

    protected function afterSave(): void
    {
        $modelId = $this->data['model_id'] ?? null;

        $this->record->models()->sync(
            $modelId ? [(int) $modelId] : [],
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
