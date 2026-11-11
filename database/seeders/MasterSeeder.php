<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\DashboardSetting;
use App\Models\Model;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class MasterSeeder extends Seeder
{
    /**
     * Seed a small sample of master data and setup CTQ.
     */
    public function run(): void
    {
        $types = collect(['APPEARANCE', 'FUNCTION', 'FIT & COMFORT'])
            ->mapWithKeys(fn (string $name): array => [
                $name => CtqType::query()->firstOrCreate(['name' => $name]),
            ]);

        $areas = collect(['Assembly', 'Stitching', 'Cutting'])
            ->mapWithKeys(fn (string $name): array => [
                $name => Area::query()->firstOrCreate(['name' => $name]),
            ]);

        $cells = [
            ['name' => 'F1-1', 'factory' => 'Factory 1'],
            ['name' => 'F1-2', 'factory' => 'Factory 1'],
            ['name' => 'F2-1', 'factory' => 'Factory 2'],
            ['name' => 'F2-2', 'factory' => 'Factory 2'],
        ];

        foreach ($cells as $cell) {
            Cell::query()->firstOrCreate($cell);
        }

        $galaxy = Model::query()->firstOrCreate(['name' => 'GALAXY 8 M']);
        $duramo = Model::query()->firstOrCreate(['name' => 'DURAMO SL2 M']);

        $backHeight = ModelProcess::query()->firstOrCreate(
            [
                'model_id' => $galaxy->id,
                'area_id' => $areas['Assembly']->id,
                'name' => 'Back height/ Quarter',
            ],
            [
                'ctq_type_id' => $types['APPEARANCE']->id,
                'qty_check_default' => 20,
                'sort_order' => 1,
                'is_active' => true,
            ],
        );

        $stitching = ModelProcess::query()->firstOrCreate(
            [
                'model_id' => $galaxy->id,
                'area_id' => $areas['Stitching']->id,
                'name' => 'Stitching',
            ],
            [
                'ctq_type_id' => $types['APPEARANCE']->id,
                'qty_check_default' => 20,
                'is_usp' => true,
                'sort_order' => 2,
                'is_active' => true,
            ],
        );

        foreach ([
            [$backHeight, 'LINE UP', 1],
            [$backHeight, 'HEEL HEIGHT', 2],
            [$stitching, 'Jahitan terputus/jahitan tidak di kunci', 1],
        ] as [$process, $name, $sortOrder]) {
            ProcessDefect::query()->firstOrCreate(
                ['model_process_id' => $process->id, 'name' => $name],
                ['sort_order' => $sortOrder, 'is_active' => true],
            );
        }

        PurchaseOrder::query()->firstOrCreate(
            ['po_number' => '902069753'],
            [
                'pwi_no' => '202512120727',
                'model_id' => $galaxy->id,
                'article' => 'KZ8978',
                'qty_order' => 1218,
                'destination' => 'U.S.A',
            ],
        );

        PurchaseOrder::query()->firstOrCreate(
            ['po_number' => 'MTF-0046039874'],
            [
                'model_id' => $duramo->id,
                'article' => 'ID9474',
                'qty_order' => 990,
                'destination' => 'Indonesia',
            ],
        );

        $settings = [
            'master_weight_rqc' => 50,
            'master_weight_tqc' => 50,
            'rqc_sample_size' => 20,
            'tqc_target_per_hour' => 120,
            'tqc_hours' => 8,
        ];

        foreach ($settings as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        DashboardSetting::query()->updateOrCreate(
            ['id' => 1],
            DashboardSetting::defaults(),
        );
    }
}
