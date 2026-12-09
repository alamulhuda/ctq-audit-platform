<?php

namespace App\Http\Controllers;

use App\Models\CtqDocument;
use App\Models\CtqDocumentAttachment;
use App\Models\CtqDocumentPoint;
use App\Models\Model as ProductionModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CtqDocumentPortalController extends Controller
{
    public function index(Request $request): Response
    {
        $allowedModelIds = $request->user()?->restrictedModelIds();

        $documents = CtqDocument::query()
            ->whereHas('model', function ($query) use ($allowedModelIds): void {
                $query->where('is_active', true)
                    ->when($allowedModelIds !== null, fn ($q) => $q->whereIn('id', $allowedModelIds));
            })
            ->with(['model:id,name,photo_path,updated_at', 'points.attachments:id,ctq_document_point_id'])
            ->get()
            ->sortBy(fn (CtqDocument $doc): string => strtolower($doc->model?->name ?? ''))
            ->map(function (CtqDocument $doc): array {
                $model = $doc->model;
                $pointsCount = $doc->points->count();
                $attachmentsCount = $doc->points->sum(fn (CtqDocumentPoint $p): int => $p->attachments->count());
                $compliantCount = $doc->points->where('result', CtqDocumentPoint::RESULT_YES)->count();

                return [
                    'id' => $doc->getKey(),
                    'model_id' => $doc->model_id,
                    'model_name' => trim($model?->name ?? '—'),
                    'image_url' => $model
                        ? $this->modelImageUrl($model->name, $model->photo_path, $model->updated_at?->timestamp)
                        : null,
                    'development_season' => $doc->development_season,
                    'audit_reference_id' => $doc->audit_reference_id,
                    'overall_status' => $doc->overall_status,
                    'points_count' => $pointsCount,
                    'compliant_count' => $compliantCount,
                    'attachments_count' => $attachmentsCount,
                    'public_url' => route('public.ctq-documents.show', ['token' => $doc->public_token]),
                    'zip_url' => route('public.ctq-documents.zip', ['token' => $doc->public_token]),
                    'updated_at' => $doc->updated_at?->format('d M Y'),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('CtqDocuments/Index', [
            'documents' => $documents,
        ]);
    }

    public function show(Request $request, ProductionModel $model): Response
    {
        if (! $request->user()?->canViewModel((int) $model->getKey())) {
            abort(403, 'Akun ini tidak memiliki akses ke dokumen model tersebut.');
        }

        $document = CtqDocument::query()
            ->where('model_id', $model->getKey())
            ->with(['points.attachments'])
            ->firstOrFail();

        $articles = array_values($document->articles ?? []);

        return Inertia::render('CtqDocuments/Show', [
            'document' => [
                'id' => $document->getKey(),
                'model_id' => $model->getKey(),
                'model_name' => trim($model->name),
                'articles' => $articles,
                'article_label' => $articles !== [] ? implode(', ', $articles) : '—',
                'image_url' => $this->modelImageUrl($model->name, $model->photo_path, $model->updated_at?->timestamp),
                'development_season' => $document->development_season ?: '—',
                'audit_reference_id' => $document->audit_reference_id ?: '—',
                'overall_status' => $document->overall_status,
                'public_url' => route('public.ctq-documents.show', ['token' => $document->public_token]),
                'zip_url' => route('public.ctq-documents.zip', ['token' => $document->public_token]),
                'points' => $document->points->map(fn (CtqDocumentPoint $point): array => [
                    'id' => $point->getKey(),
                    'point_number' => $point->point_number,
                    'title' => $point->title,
                    'criteria' => $point->criteria ?? '',
                    'result' => $point->result,
                    'attachments' => $point->attachments->map(fn (CtqDocumentAttachment $att): array => [
                        'id' => $att->getKey(),
                        'label' => $att->label,
                        'document_code' => $att->document_code,
                        'description' => $att->description,
                        'original_name' => $att->original_name,
                        'extension' => $att->fileExtension(),
                        'human_size' => $att->humanFileSize(),
                        'is_image' => (bool) $att->is_image,
                        'preview_url' => $att->is_image ? Storage::disk('public')->url($att->file_path) : null,
                        'download_url' => route('public.ctq-documents.file', ['token' => $att->public_token]),
                        'label_url' => route('public.ctq-documents.label', ['token' => $att->public_token]),
                        'label_zip_url' => route('public.ctq-documents.label-zip', ['token' => $att->public_token]),
                    ])->values()->all(),
                ])->values()->all(),
            ],
        ]);
    }

    private function modelImageUrl(string $name, ?string $photoPath = null, ?int $version = null): ?string
    {
        if ($photoPath && Storage::disk('public')->exists($photoPath)) {
            $url = Storage::disk('public')->url($photoPath);

            return $version ? "{$url}?v={$version}" : $url;
        }

        $slug = Str::slug(trim($name));

        foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
            $relative = "images/models/{$slug}.{$extension}";

            if (is_file(public_path($relative))) {
                return '/'.$relative;
            }
        }

        return null;
    }
}
