<?php

namespace App\Models;

use App\Support\DashboardWidgets;
use Illuminate\Database\Eloquent\Model;

/**
 * Konfigurasi tampilan dashboard (satu baris global).
 *
 * Parameter domain/input RQC tetap di tabel `settings`.
 */
class DashboardSetting extends Model
{
    /**
     * Minggu laporan dikunci Senin-Jumat (docs/decisions/0001).
     *
     * @var array<int, int>
     */
    public const WEEK_DAYS = [1, 2, 3, 4, 5];

    /**
     * Rentang cadangan saat belum ada data RQC/TQC sama sekali.
     */
    public const FALLBACK_RANGE_DAYS = 30;

    protected $fillable = [
        'max_range_days',
        'daily_defect_threshold',
        'weekly_defect_threshold',
        'top_defect_limit',
        'findings_limit',
        'summary_widgets',
        'rqc_widgets',
    ];

    protected function casts(): array
    {
        return [
            'max_range_days' => 'integer',
            'daily_defect_threshold' => 'float',
            'weekly_defect_threshold' => 'float',
            'top_defect_limit' => 'integer',
            'findings_limit' => 'integer',
            'summary_widgets' => 'array',
            'rqc_widgets' => 'array',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'max_range_days' => 0,
            'daily_defect_threshold' => 20,
            'weekly_defect_threshold' => 5,
            'top_defect_limit' => 10,
            'findings_limit' => 20,
            'summary_widgets' => DashboardWidgets::defaults('summary'),
            'rqc_widgets' => DashboardWidgets::defaults('rqc'),
        ];
    }

    /**
     * GET tidak boleh menulis baris baru; kalau belum ada, pakai defaults.
     */
    public static function current(): self
    {
        return static::query()->first() ?? new static(static::defaults());
    }

    public static function stored(): self
    {
        return static::query()->firstOrCreate(['id' => 1], static::defaults());
    }
}
