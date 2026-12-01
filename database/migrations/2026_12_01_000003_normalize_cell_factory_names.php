<?php

use App\Support\FactoryName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Satukan ejaan factory pada tabel cells: "F1", "Factory 1", dan "FACTORY-1"
 * dianggap satu pabrik. Ejaan lama yang dipakai bersama dipertahankan supaya
 * filter dashboard tidak menampilkan pabrik yang sama dua kali.
 *
 * Cell dengan nama sama pada dua ejaan factory tidak digabung otomatis
 * (bentrok unique `name + factory`); baris seperti itu dibiarkan dan bisa
 * dirapikan manual lewat menu Cell.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cells = DB::table('cells')->get(['id', 'name', 'factory']);

        $groups = [];

        foreach ($cells as $cell) {
            $groups[FactoryName::key($cell->factory)][] = $cell;
        }

        foreach ($groups as $rows) {
            $display = FactoryName::preferred(array_map(
                fn (object $row): string => (string) $row->factory,
                $rows,
            ));

            if ($display === null || $display === '') {
                continue;
            }

            $taken = DB::table('cells')
                ->where('factory', $display)
                ->pluck('name')
                ->mapWithKeys(fn (string $name): array => [FactoryName::cellKey($name) => true]);

            foreach ($rows as $row) {
                if ($row->factory === $display) {
                    continue;
                }

                if ($taken->has(FactoryName::cellKey($row->name))) {
                    continue;
                }

                DB::table('cells')
                    ->where('id', $row->id)
                    ->update(['factory' => $display, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Ejaan asli tidak bisa dipulihkan; tidak ada perubahan skema.
    }
};
