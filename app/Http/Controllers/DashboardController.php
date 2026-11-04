<?php

namespace App\Http\Controllers;

use App\Services\RqcDashboardService;
use App\Support\DashboardFilters;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly RqcDashboardService $rqc) {}

    /**
     * Ringkasan RQC. Sisi TQC dan angka master baru tersedia setelah impor
     * TQC (F4/F5); sekarang ditandai belum lengkap.
     */
    public function index(Request $request): Response
    {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Dashboard', [
            'filters' => $filters->toArray(),
            'filterOptions' => $this->rqc->filterOptions($filters),
            'summary' => $this->rqc->summary($filters),
            'series' => $this->rqc->series($filters),
            'areas' => $this->rqc->areas($filters),
            'topDefects' => $this->rqc->topDefects($filters),
            'settings' => $this->rqc->settings(),
            'tqc' => ['available' => false],
            'focus' => $this->rqc->focusLabels($filters),
        ]);
    }

    /**
     * Halaman RQC: panel per area/proses dari setup model, top defect, temuan.
     */
    public function rqc(Request $request): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $model = $this->rqc->resolveModel($filters);

        if ($model && ! $filters->modelId) {
            $filters = $filters->withModel($model['id']);
        }

        return Inertia::render('Dashboard/Rqc', [
            'filters' => $filters->toArray(),
            'filterOptions' => $this->rqc->filterOptions($filters),
            'summary' => $this->rqc->summary($filters),
            'model' => $model,
            'processAreas' => $model
                ? $this->rqc->processAreas($filters, $model['id'])
                : [],
            'topDefects' => $this->rqc->topDefects($filters),
            'findings' => $this->rqc->findings($filters),
            'settings' => $this->rqc->settings(),
            'focus' => $this->rqc->focusLabels($filters),
        ]);
    }
}
