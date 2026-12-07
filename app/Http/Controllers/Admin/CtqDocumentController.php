<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCtqDocumentAttachmentRequest;
use App\Http\Requests\Admin\StoreCtqDocumentPointRequest;
use App\Http\Requests\Admin\StoreCtqDocumentRequest;
use App\Http\Requests\Admin\UpdateCtqDocumentRequest;
use App\Models\CtqDocument;
use App\Models\CtqDocumentAttachment;
use App\Models\CtqDocumentPoint;
use App\Models\Model as ProductionModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CtqDocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $documents = CtqDocument::query()
            ->with(['model:id,name,photo_path,is_active', 'updater:id,name'])
            ->withCount(['points'])
            ->withCount([
                'points as attachments_count' => function (Builder $query): void {
                    $query->join(
                        'ctq_document_attachments',
                        'ctq_document_attachments.ctq_document_point_id',
                        '=',
                        'ctq_document_points.id'
                    );
                },
            ])
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('development_season', 'like', "%{$search}%")
                        ->orWhere('audit_reference_id', 'like', "%{$search}%")
                        ->orWhereHas('model', fn (Builder $m) => $m->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(in_array($status, [CtqDocument::STATUS_DRAFT, CtqDocument::STATUS_PASSED, CtqDocument::STATUS_FAILED], true), fn (Builder $q) => $q->where('overall_status', $status))
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (CtqDocument $doc): array => [
                'id' => $doc->getKey(),
                'model_id' => $doc->model_id,
                'model_name' => $doc->model?->name ?? '—',
                'model_is_active' => (bool) ($doc->model?->is_active ?? false),
                'development_season' => $doc->development_season,
                'audit_reference_id' => $doc->audit_reference_id,
                'overall_status' => $doc->overall_status,
                'points_count' => (int) $doc->points_count,
                'attachments_count' => (int) $doc->attachments_count,
                'updated_by_name' => $doc->updater?->name,
                'updated_at' => $doc->updated_at?->format('d M Y H:i'),
                'public_url' => route('public.ctq-documents.show', ['token' => $doc->public_token]),
            ]);

        $availableModels = ProductionModel::query()
            ->active()
            ->whereDoesntHave('ctqDocument')
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Admin/CtqDocuments/Index', [
            'documents' => $documents,
            'availableModels' => $availableModels,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function store(StoreCtqDocumentRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $document = CtqDocument::query()->create([
            'model_id' => $data['model_id'],
            'articles' => $this->normalizeArticles($data['articles'] ?? []),
            'development_season' => filled($data['development_season'] ?? null) ? trim((string) $data['development_season']) : null,
            'audit_reference_id' => filled($data['audit_reference_id'] ?? null) ? trim((string) $data['audit_reference_id']) : null,
            'overall_status' => $data['overall_status'],
            'created_by' => $request->user()?->getKey(),
            'updated_by' => $request->user()?->getKey(),
        ]);

        return redirect()
            ->route('admin.ctq-documents.edit', $document)
            ->with('success', 'CTQ Document berhasil dibuat. Silakan tambahkan Assessment Point dan bukti dokumen.');
    }

    public function edit(CtqDocument $ctqDocument): Response
    {
        $ctqDocument->load([
            'model:id,name,photo_path,is_active',
            'points.attachments',
        ]);

        $nextPointNumber = ((int) $ctqDocument->points->max('point_number')) + 1;

        return Inertia::render('Admin/CtqDocuments/Edit', [
            'document' => [
                'id' => $ctqDocument->getKey(),
                'model_id' => $ctqDocument->model_id,
                'model_name' => $ctqDocument->model?->name ?? '—',
                'articles' => array_values($ctqDocument->articles ?? []),
                'development_season' => $ctqDocument->development_season ?? '',
                'audit_reference_id' => $ctqDocument->audit_reference_id ?? '',
                'overall_status' => $ctqDocument->overall_status,
                'public_token' => $ctqDocument->public_token,
                'public_url' => route('public.ctq-documents.show', ['token' => $ctqDocument->public_token]),
                'zip_url' => route('public.ctq-documents.zip', ['token' => $ctqDocument->public_token]),
                'portal_url' => route('ctq-documents.show', ['model' => $ctqDocument->model_id]),
                'next_point_number' => $nextPointNumber,
                'points' => $ctqDocument->points->map(fn (CtqDocumentPoint $point): array => [
                    'id' => $point->getKey(),
                    'point_number' => $point->point_number,
                    'title' => $point->title,
                    'criteria' => $point->criteria ?? '',
                    'result' => $point->result,
                    'sort_order' => $point->sort_order,
                    'attachments' => $point->attachments->map(fn (CtqDocumentAttachment $att): array => [
                        'id' => $att->getKey(),
                        'label' => $att->label,
                        'document_code' => $att->document_code ?? '',
                        'description' => $att->description ?? '',
                        'original_name' => $att->original_name,
                        'mime_type' => $att->mime_type,
                        'extension' => $att->fileExtension(),
                        'human_size' => $att->humanFileSize(),
                        'is_image' => (bool) $att->is_image,
                        'preview_url' => $att->is_image ? Storage::disk('public')->url($att->file_path) : null,
                        'download_url' => route('public.ctq-documents.file', ['token' => $att->public_token]),
                        'public_token' => $att->public_token,
                    ])->values()->all(),
                ])->values()->all(),
            ],
        ]);
    }

    public function update(UpdateCtqDocumentRequest $request, CtqDocument $ctqDocument): RedirectResponse
    {
        $data = $request->validated();

        $ctqDocument->update([
            'articles' => $this->normalizeArticles($data['articles'] ?? []),
            'development_season' => filled($data['development_season'] ?? null) ? trim((string) $data['development_season']) : null,
            'audit_reference_id' => filled($data['audit_reference_id'] ?? null) ? trim((string) $data['audit_reference_id']) : null,
            'overall_status' => $data['overall_status'],
            'updated_by' => $request->user()?->getKey(),
        ]);

        return back()->with('success', 'Informasi CTQ Document berhasil diperbarui.');
    }

    public function regenerateToken(Request $request, CtqDocument $ctqDocument): RedirectResponse
    {
        $ctqDocument->update([
            'public_token' => CtqDocument::generateToken(),
            'updated_by' => $request->user()?->getKey(),
        ]);

        return back()->with('success', 'Token QR Global berhasil diperbarui. Link QR lama tidak lagi berlaku.');
    }

    public function destroy(CtqDocument $ctqDocument): RedirectResponse
    {
        $ctqDocument->load('points.attachments');

        foreach ($ctqDocument->points as $point) {
            foreach ($point->attachments as $attachment) {
                if ($attachment->file_path) {
                    Storage::disk('public')->delete($attachment->file_path);
                }
            }
        }

        $modelName = $ctqDocument->model?->name ?? 'Model';
        $ctqDocument->delete();

        return redirect()
            ->route('admin.ctq-documents.index')
            ->with('success', "CTQ Document untuk {$modelName} berhasil dihapus.");
    }

    public function storePoint(StoreCtqDocumentPointRequest $request, CtqDocument $ctqDocument): RedirectResponse
    {
        $data = $request->validated();

        $ctqDocument->points()->create([
            'point_number' => $data['point_number'],
            'title' => trim($data['title']),
            'criteria' => filled($data['criteria'] ?? null) ? trim((string) $data['criteria']) : null,
            'result' => $data['result'],
            'sort_order' => $data['sort_order'] ?? $data['point_number'],
        ]);

        $ctqDocument->update(['updated_by' => $request->user()?->getKey()]);

        return back()->with('success', 'Assessment Point berhasil ditambahkan.');
    }

    public function updatePoint(StoreCtqDocumentPointRequest $request, CtqDocumentPoint $point): RedirectResponse
    {
        $data = $request->validated();

        $point->update([
            'point_number' => $data['point_number'],
            'title' => trim($data['title']),
            'criteria' => filled($data['criteria'] ?? null) ? trim((string) $data['criteria']) : null,
            'result' => $data['result'],
            'sort_order' => $data['sort_order'] ?? $data['point_number'],
        ]);

        $point->document?->update(['updated_by' => $request->user()?->getKey()]);

        return back()->with('success', 'Assessment Point berhasil diperbarui.');
    }

    public function destroyPoint(Request $request, CtqDocumentPoint $point): RedirectResponse
    {
        $point->load('attachments');

        foreach ($point->attachments as $attachment) {
            if ($attachment->file_path) {
                Storage::disk('public')->delete($attachment->file_path);
            }
        }

        $document = $point->document;
        $point->delete();
        $document?->update(['updated_by' => $request->user()?->getKey()]);

        return back()->with('success', 'Assessment Point beserta lampirannya berhasil dihapus.');
    }

    public function storeAttachment(StoreCtqDocumentAttachmentRequest $request, CtqDocumentPoint $point): RedirectResponse
    {
        $data = $request->validated();
        $uploadedFiles = $request->file('files');

        if (! is_array($uploadedFiles) || $uploadedFiles === []) {
            $single = $request->file('file');
            $uploadedFiles = $single ? [$single] : [];
        }

        $documentId = $point->ctq_document_id;
        $nextOrder = ((int) $point->attachments()->max('sort_order')) + 1;
        $label = trim($data['label']);
        $documentCode = filled($data['document_code'] ?? null) ? trim((string) $data['document_code']) : null;
        $description = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;

        foreach ($uploadedFiles as $file) {
            $path = $file->store("ctq-documents/{$documentId}", 'public');
            $mime = $file->getMimeType() ?: $file->getClientMimeType();
            $isImage = is_string($mime) && str_starts_with($mime, 'image/');

            $point->attachments()->create([
                'label' => $label,
                'document_code' => $documentCode,
                'description' => $description,
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $mime,
                'file_size' => (int) $file->getSize(),
                'is_image' => $isImage,
                'sort_order' => $nextOrder++,
                'uploaded_by' => $request->user()?->getKey(),
            ]);
        }

        $point->document?->update(['updated_by' => $request->user()?->getKey()]);

        $count = count($uploadedFiles);

        return back()->with('success', $count > 1 ? "{$count} dokumen berhasil diunggah ke label \"{$label}\"." : 'Dokumen berhasil diunggah.');
    }

    public function updateAttachment(Request $request, CtqDocumentAttachment $attachment): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:255'],
            'document_code' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $attachment->update([
            'label' => trim($data['label']),
            'document_code' => filled($data['document_code'] ?? null) ? trim((string) $data['document_code']) : null,
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
        ]);

        $attachment->point?->document?->update(['updated_by' => $request->user()?->getKey()]);

        return back()->with('success', 'Label dokumen berhasil diperbarui.');
    }

    public function updateLabelGroup(Request $request, CtqDocumentPoint $point): RedirectResponse
    {
        $data = $request->validate([
            'old_label' => ['required', 'string', 'max:255'],
            'label' => ['required', 'string', 'max:255'],
            'document_code' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $oldKey = mb_strtolower(trim($data['old_label']));
        $newLabel = trim($data['label']);
        $newCode = filled($data['document_code'] ?? null) ? trim((string) $data['document_code']) : null;
        $newDesc = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;

        $point->attachments()
            ->get()
            ->filter(fn (CtqDocumentAttachment $att): bool => mb_strtolower(trim($att->label)) === $oldKey)
            ->each(function (CtqDocumentAttachment $att) use ($newLabel, $newCode, $newDesc): void {
                $att->update([
                    'label' => $newLabel,
                    'document_code' => $newCode,
                    'description' => $newDesc,
                ]);
            });

        $point->document?->update(['updated_by' => $request->user()?->getKey()]);

        return back()->with('success', "Label dokumen berhasil diubah menjadi \"{$newLabel}\".");
    }

    public function destroyAttachment(Request $request, CtqDocumentAttachment $attachment): RedirectResponse
    {
        if ($attachment->file_path) {
            Storage::disk('public')->delete($attachment->file_path);
        }

        $document = $attachment->point?->document;
        $attachment->delete();
        $document?->update(['updated_by' => $request->user()?->getKey()]);

        return back()->with('success', 'Dokumen berhasil dihapus.');
    }

    /**
     * @param  array<int, mixed>  $articles
     * @return list<string>
     */
    private function normalizeArticles(array $articles): array
    {
        return collect($articles)
            ->map(fn ($item): string => trim((string) $item))
            ->filter(fn (string $item): bool => $item !== '')
            ->unique(fn (string $item): string => mb_strtolower($item))
            ->values()
            ->all();
    }
}
