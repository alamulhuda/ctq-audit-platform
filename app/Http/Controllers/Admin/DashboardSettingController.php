<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DashboardSetting;
use App\Support\DashboardWidgets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardSettingController extends Controller
{
    public function edit(): Response
    {
        $setting = DashboardSetting::current();

        return Inertia::render('Admin/DashboardSettings/Edit', [
            'setting' => [
                'daily_defect_threshold' => (float) $setting->daily_defect_threshold,
                'weekly_defect_threshold' => (float) $setting->weekly_defect_threshold,
                'chart_point_width' => (int) $setting->chart_point_width,
                'top_defect_limit' => (int) $setting->top_defect_limit,
                'findings_limit' => (int) $setting->findings_limit,
                'panel_row_limit' => (int) $setting->panel_row_limit,
                'summary_widgets' => DashboardWidgets::normalize('summary', $setting->summary_widgets),
                'rqc_widgets' => DashboardWidgets::normalize('rqc', $setting->rqc_widgets),
            ],
            'widgetCatalog' => [
                'summary' => DashboardWidgets::summary(),
                'rqc' => DashboardWidgets::rqc(),
            ],
            'limits' => [
                'chart_point_width_min' => DashboardSetting::CHART_POINT_WIDTH_MIN,
                'chart_point_width_max' => DashboardSetting::CHART_POINT_WIDTH_MAX,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'daily_defect_threshold' => ['required', 'numeric', 'min:0', 'max:100'],
            'weekly_defect_threshold' => ['required', 'numeric', 'min:0', 'max:100'],
            'chart_point_width' => [
                'required',
                'integer',
                'min:'.DashboardSetting::CHART_POINT_WIDTH_MIN,
                'max:'.DashboardSetting::CHART_POINT_WIDTH_MAX,
            ],
            'top_defect_limit' => ['required', 'integer', 'min:1', 'max:50'],
            'findings_limit' => ['required', 'integer', 'min:1', 'max:200'],
            'panel_row_limit' => ['required', 'integer', 'min:1', 'max:30'],
            'summary_widgets' => ['array'],
            'summary_widgets.*' => ['string', Rule::in(array_keys(DashboardWidgets::summary()))],
            'rqc_widgets' => ['array'],
            'rqc_widgets.*' => ['string', Rule::in(array_keys(DashboardWidgets::rqc()))],
        ]);

        DashboardSetting::stored()->update([
            'daily_defect_threshold' => (float) $validated['daily_defect_threshold'],
            'weekly_defect_threshold' => (float) $validated['weekly_defect_threshold'],
            'chart_point_width' => (int) $validated['chart_point_width'],
            'top_defect_limit' => (int) $validated['top_defect_limit'],
            'findings_limit' => (int) $validated['findings_limit'],
            'panel_row_limit' => (int) $validated['panel_row_limit'],
            'summary_widgets' => DashboardWidgets::normalize('summary', $validated['summary_widgets'] ?? []),
            'rqc_widgets' => DashboardWidgets::normalize('rqc', $validated['rqc_widgets'] ?? []),
        ]);

        return back()->with('success', 'Pengaturan tampilan dashboard berhasil disimpan.');
    }

    public function reset(): RedirectResponse
    {
        DashboardSetting::stored()->update(DashboardSetting::defaults());

        return back()->with('success', 'Pengaturan tampilan dashboard dikembalikan ke bawaan.');
    }
}
