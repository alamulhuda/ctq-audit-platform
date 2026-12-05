<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cell;
use App\Models\TqcImport;
use App\Services\TqcCalendarSyncService;
use App\Services\TqcImportService;
use App\Support\Tqc\TqcParseException;
use App\Support\Tqc\TqcTemplateBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TqcImportController extends Controller
{
    public function upload(Request $request, TqcCalendarSyncService $calendarSync): Response
    {
        return Inertia::render('Admin/Tqc/Import', [
            'preview' => $request->session()->get('tqc_import_preview'),
            'result' => $request->session()->get('tqc_import_result'),
            'uploadedToken' => $request->session()->get('tqc_import_token'),
            'uploadedName' => $request->session()->get('tqc_import_name'),
            'unmappedArticles' => $calendarSync->unmappedArticleCodes(10),
            'pendingCalendar' => $calendarSync->pendingCount(),
        ]);
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        $directory = 'tqc-templates';
        $disk->makeDirectory($directory);

        $relative = $directory.'/template-tqc-'.now()->format('Ymd-His-u').'.xlsx';
        $absolute = $disk->path($relative);

        (new TqcTemplateBuilder(
            factories: Cell::query()->select('factory')->distinct()->orderBy('factory')->pluck('factory')->all(),
            cells: Cell::query()->orderBy('name')->pluck('name')->unique()->values()->all(),
        ))->write($absolute);

        return response()->download($absolute, 'template-impor-tqc.xlsx')->deleteFileAfterSend();
    }

    public function preview(Request $request, TqcImportService $service): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:51200', 'mimes:xlsx,xls,csv,txt'],
        ]);

        $file = $request->file('file');
        $relative = $file->store('tqc-imports', 'local');
        $absolute = Storage::disk('local')->path($relative);

        try {
            $preview = $service->preview($absolute);
        } catch (TqcParseException $exception) {
            Storage::disk('local')->delete($relative);

            return back()->with('error', $exception->getMessage());
        }

        return back()
            ->with('tqc_import_preview', $preview)
            ->with('tqc_import_token', $relative)
            ->with('tqc_import_name', $file->getClientOriginalName());
    }

    public function store(Request $request, TqcImportService $service, TqcCalendarSyncService $calendarSync): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['nullable', 'string'],
            'file_name' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'max:51200', 'mimes:xlsx,xls,csv,txt'],
        ]);

        $disk = Storage::disk('local');
        $relative = null;
        $originalName = 'tqc-import.xlsx';

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $relative = $file->store('tqc-imports', 'local');
            $originalName = $file->getClientOriginalName();
        } elseif (filled($data['token'] ?? null) && str_starts_with((string) $data['token'], 'tqc-imports/') && $disk->exists((string) $data['token'])) {
            $relative = (string) $data['token'];
            $originalName = filled($data['file_name'] ?? null) ? (string) $data['file_name'] : basename($relative);
        }

        if ($relative === null) {
            return back()->with('error', 'Unggah file CSV/XLSX TQC terlebih dahulu.');
        }

        try {
            $import = $service->import($disk->path($relative), $originalName, $request->user());
        } catch (TqcParseException $exception) {
            return back()->with('error', $exception->getMessage());
        } finally {
            $disk->delete($relative);
        }

        return back()
            ->with('tqc_import_result', [
                'id' => $import->getKey(),
                'file_name' => $import->file_name,
                'rows_read' => $import->rows_read,
                'rows_imported' => $import->rows_imported,
                'rows_created' => $import->rows_created,
                'rows_skipped' => $import->rows_skipped,
                'rows_failed' => $import->rows_failed,
                'defect_qty' => $import->defect_qty,
                'unmapped_articles' => $calendarSync->unmappedArticleCodes(10),
                'pending_calendar' => $calendarSync->pendingCount(),
            ])
            ->with('success', "Impor TQC selesai: {$import->rows_imported} baris diproses, {$import->rows_created} pemeriksaan baru.");
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = (string) $request->query('sort', 'created_at');
        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['created_at', 'file_name', 'status', 'rows_imported', 'defect_qty', 'rows_failed'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'created_at';

        $imports = TqcImport::query()
            ->with('user:id,name')
            ->when($search !== '', fn ($q) => $q->where('file_name', 'like', "%{$search}%"))
            ->orderBy($sortColumn, $direction)
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (TqcImport $imp): array => [
                'id' => $imp->getKey(),
                'file_name' => $imp->file_name,
                'status' => $imp->status,
                'rows_read' => (int) $imp->rows_read,
                'rows_imported' => (int) $imp->rows_imported,
                'rows_created' => (int) $imp->rows_created,
                'rows_skipped' => (int) $imp->rows_skipped,
                'rows_failed' => (int) $imp->rows_failed,
                'defect_qty' => (int) $imp->defect_qty,
                'uploader' => $imp->user?->name ?? 'Sistem',
                'created_at' => $imp->created_at?->format('d M Y H:i'),
            ]);

        return Inertia::render('Admin/Tqc/ImportsIndex', [
            'imports' => $imports,
            'filters' => [
                'search' => $search,
                'sort' => $sortColumn,
                'direction' => $direction,
            ],
        ]);
    }

    public function show(TqcImport $tqcImport): Response
    {
        $tqcImport->load('user:id,name');

        return Inertia::render('Admin/Tqc/ImportsShow', [
            'import' => [
                'id' => $tqcImport->getKey(),
                'file_name' => $tqcImport->file_name,
                'status' => $tqcImport->status,
                'rows_read' => (int) $tqcImport->rows_read,
                'rows_imported' => (int) $tqcImport->rows_imported,
                'rows_created' => (int) $tqcImport->rows_created,
                'rows_skipped' => (int) $tqcImport->rows_skipped,
                'rows_failed' => (int) $tqcImport->rows_failed,
                'defect_qty' => (int) $tqcImport->defect_qty,
                'uploader' => $tqcImport->user?->name ?? 'Sistem',
                'created_at' => $tqcImport->created_at?->format('d M Y H:i'),
                'failed_rows' => $tqcImport->failed_rows ?? [],
            ],
        ]);
    }

    public function destroy(TqcImport $tqcImport): RedirectResponse
    {
        $name = $tqcImport->file_name;
        $tqcImport->delete();

        return redirect()
            ->route('admin-v2.tqc-imports.index')
            ->with('success', "Riwayat unggah {$name} beserta pemeriksaan & kalender terkait telah dihapus.");
    }
}
