<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('default_range_days')->default(30);
            $table->string('default_period', 20)->default('auto');
            $table->decimal('daily_defect_threshold', 5, 2)->default(20);
            $table->decimal('weekly_defect_threshold', 5, 2)->default(5);
            $table->json('week_days')->nullable();
            $table->unsignedTinyInteger('top_defect_limit')->default(10);
            $table->unsignedTinyInteger('findings_limit')->default(20);
            $table->json('summary_widgets')->nullable();
            $table->json('rqc_widgets')->nullable();
            $table->timestamps();
        });

        $legacy = DB::table('settings')
            ->whereIn('key', [
                'daily_defect_threshold',
                'weekly_defect_threshold',
                'week_days',
                'dashboard_default_range_days',
            ])
            ->pluck('value', 'key');

        $decode = function (string $key, mixed $default) use ($legacy): mixed {
            if (! isset($legacy[$key])) {
                return $default;
            }

            $value = json_decode((string) $legacy[$key], true);

            return $value ?? $default;
        };

        DB::table('dashboard_settings')->insert([
            'default_range_days' => max(1, (int) $decode('dashboard_default_range_days', 30)),
            'default_period' => 'auto',
            'daily_defect_threshold' => (float) $decode('daily_defect_threshold', 20),
            'weekly_defect_threshold' => (float) $decode('weekly_defect_threshold', 5),
            'week_days' => json_encode($decode('week_days', [1, 2, 3, 4, 5])),
            'top_defect_limit' => 10,
            'findings_limit' => 20,
            'summary_widgets' => json_encode([
                'gauges',
                'stats',
                'trend',
                'area_chart',
                'top_defects',
                'tqc_notice',
            ]),
            'rqc_widgets' => json_encode([
                'summary_stats',
                'area_panels',
                'top_defects',
                'area_chart',
                'findings',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Pindah ke dashboard_settings supaya setup input RQC tidak lagi
        // menyimpan parameter tampilan.
        DB::table('settings')->whereIn('key', [
            'daily_defect_threshold',
            'weekly_defect_threshold',
            'week_days',
            'dashboard_default_range_days',
        ])->delete();
    }

    public function down(): void
    {
        $dashboard = DB::table('dashboard_settings')->first();

        if ($dashboard) {
            $settings = [
                'daily_defect_threshold' => $dashboard->daily_defect_threshold,
                'weekly_defect_threshold' => $dashboard->weekly_defect_threshold,
                'week_days' => $dashboard->week_days,
                'dashboard_default_range_days' => $dashboard->default_range_days,
            ];

            foreach ($settings as $key => $value) {
                DB::table('settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'updated_at' => now(), 'created_at' => now()],
                );
            }
        }

        Schema::dropIfExists('dashboard_settings');
    }
};
