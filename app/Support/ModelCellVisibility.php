<?php

namespace App\Support;

use App\Models\ModelCell;

/**
 * Cell yang boleh dihitung di dashboard auditor untuk satu model.
 *
 * Model yang sudah punya penugasan cell hanya menghitung cell aktif; cell
 * yang disembunyikan tidak menyumbang sampel/defect sama sekali. Model tanpa
 * penugasan tidak dibatasi (perilaku lama / fallback data).
 */
final class ModelCellVisibility
{
    /**
     * @return array<int, int>|null Null berarti tanpa batasan.
     */
    public static function forModel(?int $modelId): ?array
    {
        if (! $modelId) {
            return null;
        }

        $assignments = ModelCell::query()
            ->where('model_id', $modelId)
            ->get(['cell_id', 'is_active']);

        if ($assignments->isEmpty()) {
            return null;
        }

        return $assignments
            ->filter(fn (ModelCell $assignment): bool => $assignment->is_active)
            ->pluck('cell_id')
            ->map(fn (mixed $cellId): int => (int) $cellId)
            ->values()
            ->all();
    }
}
