<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tqc_inspections', function (Blueprint $table) {
            $table->foreignId('article_id')
                ->nullable()
                ->after('purchase_order_id')
                ->constrained('articles')
                ->restrictOnDelete();

            // Artikel ikut menjadi bagian kunci pemeriksaan supaya dua
            // artikel pada PO/seq yang sama tidak saling menimpa.
            $table->dropUnique('tqc_inspections_row_unique');
            $table->unique(
                ['inspected_date', 'time_start', 'cell_id', 'purchase_order_id', 'article_id', 'seq'],
                'tqc_inspections_row_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('tqc_inspections', function (Blueprint $table) {
            $table->dropUnique('tqc_inspections_row_unique');
            $table->unique(
                ['inspected_date', 'time_start', 'cell_id', 'purchase_order_id', 'seq'],
                'tqc_inspections_row_unique',
            );
            $table->dropConstrainedForeignId('article_id');
        });
    }
};
