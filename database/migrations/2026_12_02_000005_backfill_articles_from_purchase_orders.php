<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill master artikel dari kolom teks `purchase_orders.article`.
 *
 * Satu kode artikel hanya boleh menempel ke satu model. Bila kode yang sama
 * muncul pada model berbeda, artikel tetap dibuat sekali dan dipetakan ke
 * model pertama; PO lain tetap menyimpan article_id agar riwayat tidak hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $normalize = static function (?string $value): ?string {
            if ($value === null) {
                return null;
            }

            $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

            return $value === '' ? null : mb_strtoupper($value);
        };

        $articles = [];

        DB::table('purchase_orders')
            ->whereNotNull('article')
            ->where('article', '!=', '')
            ->orderBy('id')
            ->select(['id', 'model_id', 'article'])
            ->get()
            ->each(function (object $order) use (&$articles, $normalize, $now): void {
                $code = $normalize((string) $order->article);

                if ($code === null) {
                    return;
                }

                if (! isset($articles[$code])) {
                    $existing = DB::table('articles')->where('code', $code)->value('id');

                    $articles[$code] = $existing !== null
                        ? (int) $existing
                        : (int) DB::table('articles')->insertGetId([
                            'code' => $code,
                            'name' => null,
                            'is_active' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                }

                $articleId = $articles[$code];

                DB::table('purchase_orders')
                    ->where('id', $order->id)
                    ->update([
                        'article_id' => $articleId,
                        'article' => $code,
                        'updated_at' => $now,
                    ]);

                $attached = DB::table('article_model')
                    ->where('article_id', $articleId)
                    ->exists();

                if (! $attached && $order->model_id !== null) {
                    DB::table('article_model')->insertOrIgnore([
                        'article_id' => $articleId,
                        'model_id' => $order->model_id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });

        DB::table('tqc_inspections')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
            ->whereNotNull('purchase_orders.article_id')
            ->whereNull('tqc_inspections.article_id')
            ->select(['tqc_inspections.id', 'purchase_orders.article_id'])
            ->orderBy('tqc_inspections.id')
            ->chunkById(500, function ($rows) use ($now): void {
                foreach ($rows as $row) {
                    DB::table('tqc_inspections')
                        ->where('id', $row->id)
                        ->update([
                            'article_id' => $row->article_id,
                            'updated_at' => $now,
                        ]);
                }
            }, 'tqc_inspections.id', 'id');
    }

    public function down(): void
    {
        DB::table('tqc_inspections')->update(['article_id' => null]);
        DB::table('purchase_orders')->update(['article_id' => null]);
    }
};
