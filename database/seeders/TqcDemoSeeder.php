<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Cell;
use App\Models\PurchaseOrder;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcImport;
use App\Models\TqcInspection;
use App\Models\User;
use App\Services\TqcCalendarSyncService;
use App\Services\TqcImportService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Data demo TQC: dua unggahan CSV (bulan lalu + bulan berjalan), sehingga
 * Riwayat Unggah TQC, Data TQC, dan Kalender Produksi TQC langsung berisi.
 *
 * Skenario sengaja tidak lengkap supaya widget cakupan menunjukkan semua
 * keadaan: F1-1 lengkap, F1-2 bolong sebagian, F2-1 lengkap dari input manual,
 * F2-2 belum tercatat.
 *
 * Jalankan: php artisan db:seed --class=TqcDemoSeeder
 */
class TqcDemoSeeder extends Seeder
{
    private const FILE_PREFIX = 'demo-tqc-';

    /**
     * Defect contoh per tanggal: nama, kode, qty, kode jam ERP, seq.
     *
     * @var array<int, array{0: string, 1: string, 2: int, 3: string, 4: int}>
     */
    private const DEFECTS = [
        ['LINE UP', 'D001', 2, 'A007', 1],
        ['HEEL HEIGHT', 'D002', 1, 'A007', 1],
        ['JAHITAN LEPAS', 'F001', 1, 'A013', 2],
        ['LEBIH LEM', 'C001', 1, 'A013', 2],
    ];

    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public function run(TqcImportService $service): void
    {
        if (! PurchaseOrder::query()->exists()) {
            $this->call(MasterSeeder::class);
        }

        $admin = User::query()->where('role', UserRole::Admin->value)->first();

        if ($admin === null) {
            $this->call(UserSeeder::class);
            $admin = User::query()->where('role', UserRole::Admin->value)->firstOrFail();
        }

        $f11 = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $f12 = Cell::query()->where('name', 'F1-2')->firstOrFail();
        $f21 = Cell::query()->where('name', 'F2-1')->firstOrFail();

        $galaxy = PurchaseOrder::query()->where('po_number', '902069753')->with('model')->firstOrFail();
        $duramo = PurchaseOrder::query()->where('po_number', 'MTF-0046039874')->with('model')->firstOrFail();

        foreach ([$galaxy, $duramo] as $order) {
            if ($order->article_id !== null && $order->model !== null) {
                $order->model->articles()->syncWithoutDetaching([$order->article_id]);
            }
        }

        $today = CarbonImmutable::today();
        $lastMonth = $today->subMonthNoOverflow()->startOfMonth();
        $lastMonthDays = $this->weekdays($lastMonth, $lastMonth->endOfMonth(), 5);
        $thisMonthDays = $this->weekdays($today->startOfMonth(), $today);

        // Unggahan demo dibuat ulang agar riwayat tidak menumpuk saat seeder diulang.
        $this->purgeDemoImports();

        $imports = 0;

        if ($lastMonthDays !== []) {
            $imports += $this->importFile(
                $service,
                $admin,
                'demo-tqc-'.$lastMonth->format('Y-m').'-a.csv',
                array_merge(
                    $this->csvLines($lastMonthDays, $f11, $galaxy),
                    $this->csvLines($lastMonthDays, $f12, $duramo),
                ),
            );
        }

        if ($thisMonthDays !== []) {
            $thisMonth = $today->startOfMonth();

            $imports += $this->importFile(
                $service,
                $admin,
                'demo-tqc-'.$thisMonth->format('Y-m').'-b.csv',
                array_merge(
                    $this->csvLines($thisMonthDays, $f11, $galaxy),
                    // F1-2 hanya tercatat pada hari kerja pertama, sisanya sengaja bolong.
                    $this->csvLines(array_slice($thisMonthDays, 0, 1), $f12, $duramo),
                ),
            );

            // F2-1 berproduksi bersih (tanpa defect) sepanjang bulan: penyebut manual.
            foreach ($thisMonthDays as $date) {
                TqcDailyCheck::query()->firstOrCreate(
                    [
                        'check_date' => $date,
                        'cell_id' => $f21->id,
                        'model_id' => $galaxy->model_id,
                    ],
                    [
                        'target_per_hour' => 120,
                        'hours' => 8,
                        'origin' => TqcDailyCheck::ORIGIN_MANUAL,
                    ],
                );
            }

            foreach ($lastMonthDays as $date) {
                TqcDailyCheck::query()->firstOrCreate(
                    [
                        'check_date' => $date,
                        'cell_id' => $f21->id,
                        'model_id' => $galaxy->model_id,
                    ],
                    [
                        'target_per_hour' => 120,
                        'hours' => 8,
                        'origin' => TqcDailyCheck::ORIGIN_MANUAL,
                    ],
                );
            }
        }

        app(TqcCalendarSyncService::class)->sync();

        $this->command?->info(sprintf(
            'Demo TQC: %d unggahan, %d pemeriksaan, %d defect, %d hari produksi.',
            $imports,
            TqcInspection::query()->count(),
            TqcDefect::query()->count(),
            TqcDailyCheck::query()->count(),
        ));
    }

    private function purgeDemoImports(): void
    {
        TqcImport::query()
            ->where('file_name', 'like', self::FILE_PREFIX.'%')
            ->get()
            ->each(fn (TqcImport $import) => $import->delete());
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function importFile(TqcImportService $service, User $user, string $fileName, array $lines): int
    {
        if ($lines === []) {
            return 0;
        }

        $path = tempnam(sys_get_temp_dir(), 'tqc-demo').'.csv';
        file_put_contents($path, $this->csv($lines));

        try {
            $service->import($path, $fileName, $user);

            return 1;
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param  array<int, string>  $dates
     * @return array<int, string>
     */
    private function csvLines(array $dates, Cell $cell, PurchaseOrder $order): array
    {
        $lines = [];
        $model = $order->model?->name ?? '';

        foreach ($dates as $date) {
            $label = $this->indonesianDate($date);

            foreach (self::DEFECTS as [$defect, $code, $qty, $timeCode, $seq]) {
                $lines[] = implode(',', [
                    $label,
                    $timeCode,
                    '',
                    $cell->name,
                    $order->po_number,
                    $seq,
                    'Assembly',
                    $defect,
                    $order->pwi_no ?? '',
                    $order->article ?? '',
                    $order->destination ?? '',
                    $model,
                    $code,
                    $qty,
                    960,
                ]);
            }
        }

        return $lines;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function csv(array $lines): string
    {
        $header = 'Tanggal,Jam Mulai,Jam Akhir,Cell,No PO,Seq,Category,Defect Name,PWI No,Article,Destination,Model,Defect Code,Qty,Qty Check';

        return "\xEF\xBB\xBF".implode("\r\n", array_merge([$header], $lines))."\r\n";
    }

    /**
     * @return array<int, string>
     */
    private function weekdays(CarbonImmutable $start, CarbonImmutable $end, ?int $limit = null): array
    {
        $dates = [];

        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            if ($date->dayOfWeekIso > 5) {
                continue;
            }

            $dates[] = $date->toDateString();

            if ($limit !== null && count($dates) >= $limit) {
                break;
            }
        }

        return $dates;
    }

    private function indonesianDate(string $date): string
    {
        $parsed = CarbonImmutable::parse($date);

        return $parsed->day.' '.self::MONTHS[$parsed->month].' '.$parsed->year;
    }
}
