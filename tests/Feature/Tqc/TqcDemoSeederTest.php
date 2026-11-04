<?php

namespace Tests\Feature\Tqc;

use App\Models\Cell;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcImport;
use App\Models\TqcInspection;
use Database\Seeders\MasterSeeder;
use Database\Seeders\TqcDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TqcDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_fills_imports_data_and_production_days(): void
    {
        $this->seed(MasterSeeder::class);
        $this->seed(TqcDemoSeeder::class);

        $this->assertGreaterThan(0, TqcImport::query()->count());
        $this->assertSame(0, TqcImport::query()->where('file_name', 'not like', 'demo-tqc-%')->count());
        $this->assertGreaterThan(0, TqcInspection::query()->count());
        $this->assertGreaterThan(0, TqcDefect::query()->count());

        $f21 = Cell::query()->where('name', 'F2-1')->sole();
        $manual = TqcDailyCheck::query()
            ->where('cell_id', $f21->id)
            ->where('origin', TqcDailyCheck::ORIGIN_MANUAL)
            ->get();

        $this->assertNotEmpty($manual);
        $this->assertTrue($manual->every(fn (TqcDailyCheck $check): bool => $check->qty_check === 960));

        $imported = TqcDailyCheck::query()->where('origin', TqcDailyCheck::ORIGIN_FILE)->count();
        $this->assertGreaterThan(0, $imported);
    }

    public function test_running_the_demo_seeder_twice_does_not_duplicate(): void
    {
        $this->seed(MasterSeeder::class);
        $this->seed(TqcDemoSeeder::class);

        $imports = TqcImport::query()->count();
        $inspections = TqcInspection::query()->count();
        $defects = TqcDefect::query()->count();
        $checks = TqcDailyCheck::query()->count();

        $this->seed(TqcDemoSeeder::class);

        $this->assertSame($imports, TqcImport::query()->count());
        $this->assertSame($inspections, TqcInspection::query()->count());
        $this->assertSame($defects, TqcDefect::query()->count());
        $this->assertSame($checks, TqcDailyCheck::query()->count());
    }
}
