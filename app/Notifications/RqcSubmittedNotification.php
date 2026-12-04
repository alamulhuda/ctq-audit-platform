<?php

namespace App\Notifications;

use App\Models\DashboardSetting;
use App\Models\RqcInspection;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class RqcSubmittedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly RqcInspection $inspection,
        private readonly string $event = 'created',
        private readonly bool $isOverflow = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $inspection = $this->inspection->loadMissing([
            'user:id,name',
            'cell:id,name',
            'model:id,name',
            'items.defects',
        ]);

        $threshold = max(0.0, (float) DashboardSetting::current()->daily_defect_threshold) / 100;
        $sample = $inspection->sample_size;
        $defect = $inspection->total_defect;
        $rate = $sample > 0 ? $defect / $sample : 0.0;
        $ratePct = round($rate * 100, 1);

        $hasStopLine = $inspection->items->contains(
            fn ($item): bool => $item->defects->contains(
                fn ($d): bool => filled($d->stop_line_duration),
            ),
        );

        $severity = match (true) {
            $rate > $threshold || $hasStopLine => 'danger',
            $this->isOverflow || $defect > 0 => 'warning',
            default => 'info',
        };

        $roving = $inspection->user?->name ?? 'Roving';
        $model = $inspection->model?->name ?? 'Model';
        $cell = $inspection->cell?->name ?? 'Cell';
        $time = RqcInspection::checkingTimeOptions()[$inspection->checking_time] ?? $inspection->checking_time;

        $verb = $this->event === 'updated' ? 'Koreksi RQC' : 'Input RQC baru';

        return [
            'event' => $this->event,
            'severity' => $severity,
            'title' => "{$verb} · {$model}",
            'message' => "{$roving} · {$cell} ({$time}) · {$defect} defect ({$ratePct}%)",
            'inspection_id' => $inspection->getKey(),
            'roving_name' => $roving,
            'model_name' => $model,
            'cell_name' => $cell,
            'checking_time_label' => $time,
            'total_defect' => $defect,
            'defect_rate' => $ratePct,
            'has_stop_line' => $hasStopLine,
            'is_overflow' => $this->isOverflow,
        ];
    }
}
