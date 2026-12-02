<?php

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Resources\Articles\ArticleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateArticle extends CreateRecord
{
    protected static string $resource = ArticleResource::class;

    protected function afterCreate(): void
    {
        $this->syncModel();
    }

    private function syncModel(): void
    {
        $modelId = $this->data['model_id'] ?? null;

        $this->record->models()->sync(
            $modelId ? [(int) $modelId] : [],
        );
    }
}
