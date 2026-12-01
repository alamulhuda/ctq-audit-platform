<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TqcDefect extends Model
{
    use LogsMasterActivity;

    public const ORIGIN_IMPORT = 'import';

    public const ORIGIN_MANUAL = 'manual';

    protected $fillable = [
        'tqc_inspection_id',
        'defect_name',
        'defect_code',
        'qty',
        'origin',
    ];

    /**
     * @return array<string, string>
     */
    public static function originOptions(): array
    {
        return [
            self::ORIGIN_IMPORT => 'Impor',
            self::ORIGIN_MANUAL => 'Manual',
        ];
    }

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(TqcInspection::class, 'tqc_inspection_id');
    }
}
