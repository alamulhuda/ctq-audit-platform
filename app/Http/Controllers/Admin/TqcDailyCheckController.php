<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\TqcDailyCheck;
use App\Services\TqcCalendarSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TqcDailyCheckController extends Controller
{
    public function index(Request $request, TqcCalendarSyncService $syncService): Response
    {
        $from = trim((string) $request->query('from', '')) ?: null;
        $to = trim((string) $request->query('to', '')) ?: null;
        $cellId = $request->integer('cell_id') ?: null;
        $modelId = $request->integer('model_id') ?: null;
        $sort = (string) $request->query('sort', 'check_date');
        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = TqcDailyCheck::query()
            ->with(['cell:id,name,factory', 'model:id,name'])
            ->when($from, fn (Builder $q, string $date) => $q->whereDate('check_date', '>=', $date))
            ->when($to, fn (Builder $q, string $date) => $q->whereDate('check_date', '<=', $date))
            ->when($cellId, fn (Builder $q, int $id) => $q->where('cell_id', $id))
            ->when($modelId, fn (Builder $q, int $id) => $q->where('model_id', $id));

        match ($sort) {
            'cell' => $query->orderBy(
                Cell::query()->select('name')->whereColumn('cells.id', 'tqc_daily_checks.cell_id')->limit(1),
                $direction,
            ),
            'model' => $query->orderBy(
                ProductionModel::query()->select('name')->whereColumn('models.id', 'tqc_daily_checks.model_id')->limit(1),
                $direction,
            ),
            'qty_check' => $query->orderByRaw('(target_per_hour * hours) '.$direction),
            'origin' => $query->orderBy('origin', $direction),
            default => $query->orderBy('check_date', $direction),
        };

        $checks = $query
            ->orderBy('cell_id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (TqcDailyCheck $c): array => [
                'id' => $c->getKey(),
                'check_date' => $c->check_date?->toDateString(),
                'check_date_label' => $c->check_date?->format('d M Y'),
                'cell_name' => $c->cell?->name,
                'factory' => $c->cell?->factory,
                'model_name' => $c->model?->name,
                'target_per_hour' => (int) $c->target_per_hour,
                'hours' => (int) $c->hours,
                'qty_check' => (int) $c->qty_check,
                'origin' => $c->origin,
                'origin_label' => TqcDailyCheck::originOptions()[$c->origin] ?? $c->origin,
            ]);

        return Inertia::render('Admin/Tqc/CalendarIndex', [
            'checks' => $checks,
            'syncStatus' => [
                'pending' => $syncService->pendingCount(),
                'unmapped_count' => $syncService->unmappedArticleCount(),
                'unmapped_codes' => $syncService->unmappedArticleCodes(10),
            ],
            'filters' => [
                'from' => $from ?? '',
                'to' => $to ?? '',
                'cell_id' => $cellId,
                'model_id' => $modelId,
                'sort' => $sort,
                'direction' => $direction,
            ],
            'options' => [
                'cells' => Cell::query()->orderBy('name')->get(['id', 'name', 'factory']),
                'models' => ProductionModel::query()->orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }

    public function sync(TqcCalendarSyncService $syncService): RedirectResponse
    {
        $summary = $syncService->sync();

        if ($summary['skipped_unmapped']) {
            return back()->with('warning', 'Belum ada artikel TQC yang dipetakan ke model. Petakan artikel dulu di Master → Artikel.');
        }

        return back()->with(
            'success',
            "Sinkronisasi selesai: {$summary['created']} dibuat, {$summary['updated']} diperbarui, {$summary['deleted']} dibersihkan ({$summary['skipped_manual']} baris manual dipertahankan).",
        );
    }

    public function show(TqcDailyCheck $tqcDailyCheck): Response
    {
        $tqcDailyCheck->load(['cell:id,name,factory', 'model:id,name']);

        $inspections = $tqcDailyCheck->inspections()
            ->with(['purchaseOrder:id,po_number', 'article:id,code'])
            ->withSum('defects as defects_qty', 'qty')
            ->orderBy('time_start')
            ->get()
            ->map(fn ($i): array => [
                'id' => $i->getKey(),
                'hour_label' => $i->hourLabel() ?? $i->time_start,
                'time_start' => $i->time_start,
                'po_number' => $i->purchaseOrder?->po_number,
                'article' => $i->article?->code,
                'seq' => $i->seq,
                'category' => $i->category,
                'defects_qty' => (int) ($i->defects_qty ?? 0),
            ])
            ->all();

        $defects = $tqcDailyCheck->defects()
            ->with('inspection.purchaseOrder:id,po_number')
            ->orderByDesc('tqc_defects.id')
            ->get()
            ->map(fn ($d): array => [
                'id' => $d->getKey(),
                'hour_label' => $d->inspection?->hourLabel() ?? $d->inspection?->time_start,
                'po_number' => $d->inspection?->purchaseOrder?->po_number,
                'category' => $d->inspection?->category,
                'defect_name' => $d->defect_name,
                'defect_code' => $d->defect_code,
                'qty' => (int) $d->qty,
                'origin' => $d->origin,
            ])
            ->all();

        $totalDefect = array_sum(array_column($defects, 'qty'));
        $rate = $tqcDailyCheck->qty_check > 0 ? round($totalDefect / $tqcDailyCheck->qty_check * 100, 2) : 0.0;

        return Inertia::render('Admin/Tqc/CalendarShow', [
            'check' => [
                'id' => $tqcDailyCheck->getKey(),
                'check_date_label' => $tqcDailyCheck->check_date?->format('d M Y'),
                'cell_name' => $tqcDailyCheck->cell?->name,
                'factory' => $tqcDailyCheck->cell?->factory,
                'model_name' => $tqcDailyCheck->model?->name,
                'target_per_hour' => (int) $tqcDailyCheck->target_per_hour,
                'hours' => (int) $tqcDailyCheck->hours,
                'qty_check' => (int) $tqcDailyCheck->qty_check,
                'origin' => $tqcDailyCheck->origin,
                'origin_label' => TqcDailyCheck::originOptions()[$tqcDailyCheck->origin] ?? $tqcDailyCheck->origin,
                'total_defect' => $totalDefect,
                'defect_rate' => $rate,
            ],
            'inspections' => $inspections,
            'defects' => $defects,
        ]);
    }

    public function update(Request $request, TqcDailyCheck $tqcDailyCheck): RedirectResponse
    {
        $data = $request->validate([
            'target_per_hour' => ['required', 'integer', 'min:1', 'max:2000'],
            'hours' => ['required', 'integer', 'min:1', 'max:24'],
        ]);

        $tqcDailyCheck->update([
            'target_per_hour' => (int) $data['target_per_hour'],
            'hours' => (int) $data['hours'],
            'origin' => TqcDailyCheck::ORIGIN_MANUAL,
        ]);

        return back()->with('success', "Target kalender diperbarui menjadi {$tqcDailyCheck->qty_check} pcs (ditandai manual).");
    }

    public function destroy(TqcDailyCheck $tqcDailyCheck): RedirectResponse
    {
        $tqcDailyCheck->delete();

        return redirect()
            ->route('admin-v2.tqc-daily-checks.index')
            ->with('success', 'Baris kalender produksi TQC dihapus.');
    }
}
