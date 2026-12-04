<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\User;
use App\Services\RqcImportService;
use App\Support\Rqc\RqcParseException;
use App\Support\Rqc\RqcTemplateBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RqcImportController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Rqc/Import', [
            'preview' => $request->session()->get('rqc_import_preview'),
            'result' => $request->session()->get('rqc_import_result'),
            'uploadedToken' => $request->session()->get('rqc_import_token'),
            'uploadedName' => $request->session()->get('rqc_import_name'),
        ]);
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        $directory = 'rqc-templates';
        $disk->makeDirectory($directory);

        $relative = $directory.'/template-rqc-'.now()->format('Ymd-His-u').'.xlsx';
        $absolute = $disk->path($relative);

        $cells = Cell::query()->orderBy('name')->pluck('name')->unique()->values()->all();
        $models = ProductionModel::query()->where('is_active', true)->orderBy('name')->pluck('name')->all();
        $areas = Area::query()->orderBy('name')->pluck('name')->all();
        $rovings = User::query()
            ->where('role', UserRole::Roving)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['nik', 'name'])
            ->map(fn (User $u): string => filled($u->nik) ? (string) $u->nik : $u->name)
            ->all();

        (new RqcTemplateBuilder(
            cells: $cells,
            models: $models,
            areas: $areas,
            rovings: $rovings,
            exampleRows: $this->buildExampleRows(),
        ))->write($absolute);

        return response()->download($absolute, 'template-impor-rqc.xlsx')->deleteFileAfterSend();
    }

    public function preview(Request $request, RqcImportService $service): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:51200', 'mimes:xlsx,xls,csv,txt'],
        ]);

        $file = $request->file('file');
        $relative = $file->store('rqc-imports', 'local');
        $absolute = Storage::disk('local')->path($relative);

        try {
            $preview = $service->preview($absolute);
        } catch (RqcParseException $exception) {
            Storage::disk('local')->delete($relative);

            return back()->with('error', $exception->getMessage());
        }

        return back()
            ->with('rqc_import_preview', $preview)
            ->with('rqc_import_token', $relative)
            ->with('rqc_import_name', $file->getClientOriginalName());
    }

    public function import(Request $request, RqcImportService $service): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['nullable', 'string'],
            'file_name' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'max:51200', 'mimes:xlsx,xls,csv,txt'],
        ]);

        $disk = Storage::disk('local');
        $relative = null;
        $originalName = 'rqc-import.xlsx';

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $relative = $file->store('rqc-imports', 'local');
            $originalName = $file->getClientOriginalName();
        } elseif (filled($data['token'] ?? null) && str_starts_with((string) $data['token'], 'rqc-imports/') && $disk->exists((string) $data['token'])) {
            $relative = (string) $data['token'];
            $originalName = filled($data['file_name'] ?? null) ? (string) $data['file_name'] : basename($relative);
        }

        if ($relative === null) {
            return back()->with('error', 'Unggah file XLSX/XLS/CSV terlebih dahulu.');
        }

        try {
            $summary = $service->import($disk->path($relative), $originalName, $request->user());
        } catch (RqcParseException $exception) {
            return back()->with('error', $exception->getMessage());
        } finally {
            $disk->delete($relative);
        }

        return back()
            ->with('rqc_import_result', $summary)
            ->with('success', "Impor RQC selesai: {$summary['sessions_created']} sesi baru, {$summary['sessions_skipped']} dilewati, {$summary['pos_created']} PO baru dibuat.");
    }

    /**
     * @return array<int, array<int, string>>|null
     */
    private function buildExampleRows(): ?array
    {
        $cell = Cell::query()->orderBy('name')->first();

        $roving = User::query()
            ->where('role', UserRole::Roving)
            ->where('is_active', true)
            ->whereHas('models', fn ($q) => $q
                ->where('models.is_active', true)
                ->whereHas('processes', fn ($p) => $p->where('is_active', true)))
            ->with(['models' => fn ($q) => $q
                ->where('models.is_active', true)
                ->whereHas('processes', fn ($p) => $p->where('is_active', true))
                ->orderBy('name')])
            ->first();

        $model = $roving?->models->first();

        if (! $cell || ! $roving || ! $model) {
            return null;
        }

        $firstProcess = ModelProcess::query()
            ->where('model_id', $model->getKey())
            ->where('is_active', true)
            ->with(['area', 'defects' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->orderBy('area_id')
            ->orderBy('sort_order')
            ->first();

        if (! $firstProcess || ! $firstProcess->area) {
            return null;
        }

        $areaProcesses = ModelProcess::query()
            ->where('model_id', $model->getKey())
            ->where('area_id', $firstProcess->area_id)
            ->where('is_active', true)
            ->with(['defects' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $rovingCode = filled($roving->nik) ? (string) $roving->nik : $roving->name;
        $date = now()->toDateString();
        $rows = [];
        $hasSampleDefect = false;

        foreach ($areaProcesses as $process) {
            $defect = $process->defects->first();

            if (! $hasSampleDefect && $defect) {
                $rows[] = [
                    $date, 'Pagi', $cell->name, $model->name, $firstProcess->area->name,
                    'PO-CONTOH-001', '', '500', $rovingCode, '',
                    $process->name, $defect->name, '1',
                    'Contoh akar masalah', 'Contoh rencana aksi perbaikan', '5 menit', 'Contoh tindakan korektif',
                ];
                $hasSampleDefect = true;
            } else {
                $rows[] = [
                    $date, 'Pagi', $cell->name, $model->name, $firstProcess->area->name,
                    'PO-CONTOH-001', '', '500', $rovingCode, '',
                    $process->name, '', '0', '', '', '', '',
                ];
            }
        }

        return $rows !== [] ? $rows : null;
    }
}
