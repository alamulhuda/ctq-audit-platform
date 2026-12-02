<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Article;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Cek relasi yang menahan penghapusan master.
 *
 * Foreign key memakai restrictOnDelete supaya riwayat tidak ikut hilang.
 * Tanpa cek ini, tombol hapus akan menghasilkan error SQL 500.
 */
final class MasterDeletion
{
    /**
     * @var array<class-string<Model>, array<string, array{0: string, 1: string}>>
     */
    private const BLOCKERS = [
        ProductionModel::class => [
            'PO' => ['purchase_orders', 'model_id'],
            'sesi RQC' => ['rqc_inspections', 'model_id'],
            'baris kalender TQC' => ['tqc_daily_checks', 'model_id'],
            'penugasan roving' => ['model_user', 'model_id'],
        ],
        Area::class => [
            'proses model' => ['model_processes', 'area_id'],
            'sesi RQC' => ['rqc_inspection_areas', 'area_id'],
        ],
        Cell::class => [
            'sesi RQC' => ['rqc_inspections', 'cell_id'],
            'pemeriksaan TQC' => ['tqc_inspections', 'cell_id'],
            'baris kalender TQC' => ['tqc_daily_checks', 'cell_id'],
        ],
        CtqType::class => [
            'proses model' => ['model_processes', 'ctq_type_id'],
            'item RQC' => ['rqc_items', 'ctq_type_id'],
        ],
        PurchaseOrder::class => [
            'sesi RQC' => ['rqc_inspections', 'purchase_order_id'],
            'pemeriksaan TQC' => ['tqc_inspections', 'purchase_order_id'],
        ],
        Article::class => [
            'PO' => ['purchase_orders', 'article_id'],
            'pemeriksaan TQC' => ['tqc_inspections', 'article_id'],
        ],
        ModelProcess::class => [
            'item RQC' => ['rqc_items', 'model_process_id'],
        ],
        ProcessDefect::class => [
            'defect RQC' => ['rqc_item_defects', 'process_defect_id'],
        ],
        User::class => [
            'sesi RQC' => ['rqc_inspections', 'user_id'],
            'input RQC' => ['rqc_inspections', 'created_by'],
        ],
    ];

    public static function allowed(Model $record): bool
    {
        return self::reason($record) === null;
    }

    /**
     * Alasan penolakan, atau null bila aman dihapus.
     */
    public static function reason(Model $record): ?string
    {
        $usage = [];

        foreach (self::BLOCKERS[$record::class] ?? [] as $label => [$table, $column]) {
            $count = DB::table($table)->where($column, $record->getKey())->count();

            if ($count > 0) {
                $usage[] = $count.' '.$label;
            }
        }

        if ($usage === []) {
            return null;
        }

        return 'Tidak bisa dihapus: masih dipakai oleh '.implode(', ', $usage).'.';
    }
}
