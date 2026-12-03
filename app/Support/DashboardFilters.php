<?php

namespace App\Support;

use App\Models\DashboardSetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Filter bersama dashboard RQC/TQC. Nilai disimpan di URL supaya tautan
 * bisa dibagikan; nilai yang tidak valid jatuh ke bawaan, bukan error.
 */
final class DashboardFilters
{
    public const AUTO = 'auto';

    public const DAILY = 'daily';

    public const WEEKLY = 'weekly';

    public const MONTHLY = 'monthly';

    /**
     * Nilai `range` di URL untuk memakai seluruh tanggal yang tersedia.
     */
    public const RANGE_ALL = 'all';

    /**
     * @var array<string, string>
     */
    public const PERIODS = [
        self::AUTO => 'Otomatis',
        self::DAILY => 'Harian',
        self::WEEKLY => 'Mingguan',
        self::MONTHLY => 'Bulanan',
    ];

    /**
     * Batas panjang rentang untuk mode otomatis.
     */
    private const AUTO_DAILY_MAX_DAYS = 31;

    private const AUTO_WEEKLY_MAX_DAYS = 120;

    private function __construct(
        public readonly CarbonImmutable $dateFrom,
        public readonly CarbonImmutable $dateTo,
        public readonly string $period,
        public readonly ?int $modelId = null,
        public readonly ?int $cellId = null,
        public readonly ?int $purchaseOrderId = null,
        public readonly ?int $processId = null,
        public readonly ?int $defectId = null,
        public readonly ?int $areaId = null,
        public readonly ?string $checkingTime = null,
        public readonly ?int $ctqTypeId = null,
        public readonly ?int $uspGroupId = null,
        public readonly bool $allDates = false,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $dashboard = DashboardSetting::current();
        $defaultDays = max(1, $dashboard->default_range_days);

        $explicitFrom = self::parseDate($request->query('date_from'));
        $explicitTo = self::parseDate($request->query('date_to'));
        $rangeParam = $request->query('range') === self::RANGE_ALL ? self::RANGE_ALL : null;

        // Dashboard auditor dibuka dengan seluruh data yang tersedia. Rentang
        // eksplisit di URL (atau preset hari) tetap menang.
        $allDates = $rangeParam === self::RANGE_ALL
            || ($rangeParam === null && $explicitFrom === null && $explicitTo === null);

        $dateTo = $explicitTo ?? CarbonImmutable::today();
        $dateFrom = $explicitFrom ?? self::earliestDate() ?? $dateTo->subDays($defaultDays - 1);

        if ($dateFrom->greaterThan($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $period = (string) $request->query('period', $dashboard->default_period);

        if (! array_key_exists($period, self::PERIODS)) {
            $period = self::AUTO;
        }

        $checkingTime = (string) $request->query('checking_time', '');

        if (! array_key_exists($checkingTime, self::checkingTimes())) {
            $checkingTime = '';
        }

        return new self(
            dateFrom: $dateFrom->startOfDay(),
            dateTo: $dateTo->startOfDay(),
            period: $period,
            modelId: self::intOrNull($request->query('model_id')),
            cellId: self::intOrNull($request->query('cell_id')),
            purchaseOrderId: self::intOrNull($request->query('purchase_order_id')),
            processId: self::intOrNull($request->query('process_id')),
            defectId: self::intOrNull($request->query('defect_id')),
            areaId: self::intOrNull($request->query('area_id')),
            checkingTime: $checkingTime !== '' ? $checkingTime : null,
            ctqTypeId: self::intOrNull($request->query('ctq_type_id')),
            uspGroupId: self::intOrNull($request->query('usp_group')),
            allDates: $allDates,
        );
    }

    /**
     * Tanggal paling awal yang punya data RQC atau TQC. Dipakai preset
     * "Semua tanggal" supaya rentang tidak menebak mundur dari hari ini.
     */
    private static function earliestDate(): ?CarbonImmutable
    {
        $dates = collect([
            DB::table('rqc_inspections')->min('inspected_date'),
            DB::table('tqc_daily_checks')->min('check_date'),
        ])->filter()->map(fn (mixed $date): string => substr((string) $date, 0, 10));

        return $dates->isEmpty()
            ? null
            : self::parseDate($dates->min());
    }

    /**
     * @return array<string, string>
     */
    public static function checkingTimes(): array
    {
        return [
            'MORNING' => 'Pagi',
            'AFTERNOON' => 'Sore',
        ];
    }

    /**
     * Salinan filter untuk rentang tanggal tertentu. Dipakai widget dashboard
     * admin yang punya rentang sendiri, terpisah dari URL dashboard auditor.
     */
    public static function forDates(
        CarbonImmutable $dateFrom,
        CarbonImmutable $dateTo,
        string $period = self::DAILY,
        ?int $modelId = null,
        ?int $cellId = null,
        ?int $purchaseOrderId = null,
    ): self {
        if ($dateFrom->greaterThan($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        if (! array_key_exists($period, self::PERIODS)) {
            $period = self::AUTO;
        }

        return new self(
            dateFrom: $dateFrom->startOfDay(),
            dateTo: $dateTo->startOfDay(),
            period: $period,
            modelId: $modelId,
            cellId: $cellId,
            purchaseOrderId: $purchaseOrderId,
        );
    }

    /**
     * Salinan filter untuk satu area setup. Area hanya mempersempit proses
     * yang dihitung, bukan dimensi tambahan pada penyebut.
     */
    public function withArea(?int $areaId): self
    {
        return new self(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            period: $this->period,
            modelId: $this->modelId,
            cellId: $this->cellId,
            purchaseOrderId: $this->purchaseOrderId,
            processId: $this->processId,
            defectId: $this->defectId,
            areaId: $areaId,
            checkingTime: $this->checkingTime,
            ctqTypeId: $this->ctqTypeId,
            uspGroupId: $this->uspGroupId,
            allDates: $this->allDates,
        );
    }

    /**
     * Salinan filter dengan satu proses setup difokuskan. Dipakai tautan dari
     * halaman tipe CTQ ke RQC Inline supaya angka yang tampil sama.
     */
    public function withProcess(?int $processId): self
    {
        return new self(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            period: $this->period,
            modelId: $this->modelId,
            cellId: $this->cellId,
            purchaseOrderId: $this->purchaseOrderId,
            processId: $processId,
            defectId: $this->defectId,
            areaId: $this->areaId,
            checkingTime: $this->checkingTime,
            ctqTypeId: $this->ctqTypeId,
            uspGroupId: $this->uspGroupId,
            allDates: $this->allDates,
        );
    }

    public function withCheckingTime(?string $checkingTime): self
    {
        return new self(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            period: $this->period,
            modelId: $this->modelId,
            cellId: $this->cellId,
            purchaseOrderId: $this->purchaseOrderId,
            processId: $this->processId,
            defectId: $this->defectId,
            areaId: $this->areaId,
            checkingTime: $checkingTime,
            ctqTypeId: $this->ctqTypeId,
            uspGroupId: $this->uspGroupId,
            allDates: $this->allDates,
        );
    }

    public function withCtqType(?int $ctqTypeId): self
    {
        return new self(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            period: $this->period,
            modelId: $this->modelId,
            cellId: $this->cellId,
            purchaseOrderId: $this->purchaseOrderId,
            processId: $this->processId,
            defectId: $this->defectId,
            areaId: $this->areaId,
            checkingTime: $this->checkingTime,
            ctqTypeId: $ctqTypeId,
            uspGroupId: $this->uspGroupId,
            allDates: $this->allDates,
        );
    }

    public function withPeriod(string $period): self
    {
        if (! array_key_exists($period, self::PERIODS)) {
            $period = self::AUTO;
        }

        return new self(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            period: $period,
            modelId: $this->modelId,
            cellId: $this->cellId,
            purchaseOrderId: $this->purchaseOrderId,
            processId: $this->processId,
            defectId: $this->defectId,
            areaId: $this->areaId,
            checkingTime: $this->checkingTime,
            ctqTypeId: $this->ctqTypeId,
            uspGroupId: $this->uspGroupId,
            allDates: $this->allDates,
        );
    }

    /**
     * Label rentang untuk judul widget, mis. "01 Nov 2026 – 14 Nov 2026".
     */
    public function rangeLabel(): string
    {
        if ($this->allDates) {
            return 'Semua tanggal';
        }

        if ($this->dateFrom->isSameDay($this->dateTo)) {
            return $this->dateFrom->format('d M Y');
        }

        return $this->dateFrom->format('d M Y').' – '.$this->dateTo->format('d M Y');
    }

    /**
     * Salinan filter dengan model terpilih. Dipakai halaman RQC agar panel
     * dan ringkasan memakai model yang sama tanpa mengubah URL.
     */
    public function withModel(int $modelId): self
    {
        return new self(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            period: $this->period,
            modelId: $modelId,
            cellId: $this->cellId,
            purchaseOrderId: $this->purchaseOrderId,
            processId: $this->processId,
            defectId: $this->defectId,
            areaId: $this->areaId,
            checkingTime: $this->checkingTime,
            ctqTypeId: $this->ctqTypeId,
            uspGroupId: $this->uspGroupId,
            allDates: $this->allDates,
        );
    }

    public function resolvedPeriod(): string
    {
        if ($this->period !== self::AUTO) {
            return $this->period;
        }

        $days = $this->days();

        if ($days <= self::AUTO_DAILY_MAX_DAYS) {
            return self::DAILY;
        }

        if ($days <= self::AUTO_WEEKLY_MAX_DAYS) {
            return self::WEEKLY;
        }

        return self::MONTHLY;
    }

    /**
     * Salinan filter dengan rentang tanggal lain, filter lain tetap.
     */
    public function withDates(CarbonImmutable $dateFrom, CarbonImmutable $dateTo): self
    {
        return new self(
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            period: $this->period,
            modelId: $this->modelId,
            cellId: $this->cellId,
            purchaseOrderId: $this->purchaseOrderId,
            processId: $this->processId,
            defectId: $this->defectId,
            areaId: $this->areaId,
            checkingTime: $this->checkingTime,
            ctqTypeId: $this->ctqTypeId,
            uspGroupId: $this->uspGroupId,
            allDates: false,
        );
    }

    /**
     * Salinan filter dengan jendela chart maksimum. Dipakai chart garis/batang
     * supaya sumbu X tidak terlalu padat; donut dan ringkasan tetap memakai
     * rentang penuh. Nilai 0 berarti tanpa batas.
     */
    public function withMaxRange(int $maxDays): self
    {
        if ($maxDays < 1) {
            return $this;
        }

        $from = $this->dateTo->subDays($maxDays - 1)->startOfDay();

        if ($from->lessThanOrEqualTo($this->dateFrom)) {
            return $this;
        }

        return new self(
            dateFrom: $from,
            dateTo: $this->dateTo,
            period: $this->period,
            modelId: $this->modelId,
            cellId: $this->cellId,
            purchaseOrderId: $this->purchaseOrderId,
            processId: $this->processId,
            defectId: $this->defectId,
            areaId: $this->areaId,
            checkingTime: $this->checkingTime,
            ctqTypeId: $this->ctqTypeId,
            uspGroupId: $this->uspGroupId,
            allDates: $this->allDates,
        );
    }

    public function days(): int
    {
        return (int) $this->dateFrom->diffInDays($this->dateTo) + 1;
    }

    public function threshold(): float
    {
        $dashboard = DashboardSetting::current();

        $percent = $this->resolvedPeriod() === self::DAILY
            ? $dashboard->daily_defect_threshold
            : $dashboard->weekly_defect_threshold;

        return max(0.0, (float) $percent) / 100;
    }

    /**
     * Index WEEKDAY() MySQL untuk hari kerja (Senin=0 ... Minggu=6).
     *
     * Minggu laporan dikunci Senin-Jumat (docs/decisions/0001). Nilai Sabtu/
     * Minggu yang tersimpan pada data lama diabaikan supaya bucket mingguan
     * dan drilldown tetap sinkron.
     *
     * @return array<int, int>
     */
    public function weekdayIndexes(): array
    {
        $days = DashboardSetting::current()->week_days;

        if (! is_array($days) || $days === []) {
            $days = [1, 2, 3, 4, 5];
        }

        $indexes = collect($days)
            ->map(fn (mixed $day): int => (int) $day)
            ->filter(fn (int $day): bool => $day >= 1 && $day <= 5)
            ->unique()
            ->sort()
            ->map(fn (int $day): int => $day - 1)
            ->values()
            ->all();

        return $indexes === [] ? [0, 1, 2, 3, 4] : $indexes;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'date_from' => $this->dateFrom->toDateString(),
            'date_to' => $this->dateTo->toDateString(),
            'period' => $this->period,
            'resolved_period' => $this->resolvedPeriod(),
            'model_id' => $this->modelId,
            'cell_id' => $this->cellId,
            'purchase_order_id' => $this->purchaseOrderId,
            'process_id' => $this->processId,
            'defect_id' => $this->defectId,
            'area_id' => $this->areaId,
            'checking_time' => $this->checkingTime,
            'ctq_type_id' => $this->ctqTypeId,
            'usp_group' => $this->uspGroupId,
            'range' => $this->allDates ? self::RANGE_ALL : null,
        ];
    }

    private static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }

    private static function intOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (int) $value;

        return $number > 0 ? $number : null;
    }
}
