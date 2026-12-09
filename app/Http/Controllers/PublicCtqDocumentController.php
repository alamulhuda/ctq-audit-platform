<?php

namespace App\Http\Controllers;

use App\Models\CtqDocument;
use App\Models\CtqDocumentAttachment;
use App\Models\CtqDocumentPoint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class PublicCtqDocumentController extends Controller
{
    public function downloadFile(string $token): StreamedResponse|BinaryFileResponse
    {
        $attachment = CtqDocumentAttachment::query()
            ->where('public_token', $token)
            ->firstOrFail();

        $disk = Storage::disk('public');

        if (! $attachment->file_path || ! $disk->exists($attachment->file_path)) {
            abort(404, 'File dokumen tidak ditemukan di penyimpanan.');
        }

        $downloadName = $attachment->original_name ?: basename($attachment->file_path);

        return $disk->download($attachment->file_path, $downloadName);
    }

    public function showBundle(string $token): Response
    {
        $document = CtqDocument::query()
            ->where('public_token', $token)
            ->with(['model:id,name', 'points.attachments'])
            ->firstOrFail();

        $totalFiles = $document->points->sum(fn (CtqDocumentPoint $p): int => $p->attachments->count());
        $articles = array_values($document->articles ?? []);

        return Inertia::render('CtqDocuments/PublicBundle', [
            'document' => [
                'model_name' => trim($document->model?->name ?? '—'),
                'articles' => $articles,
                'article_label' => $articles !== [] ? implode(', ', $articles) : '—',
                'development_season' => $document->development_season ?: '—',
                'audit_reference_id' => $document->audit_reference_id ?: '—',
                'overall_status' => $document->overall_status,
                'total_files' => $totalFiles,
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
                        'label_zip_url' => route('public.ctq-documents.label-zip', ['token' => $att->public_token]),
                    ])->values()->all(),
                ])->values()->all(),
            ],
        ]);
    }

    public function downloadBundleZip(string $token): BinaryFileResponse
    {
        $document = CtqDocument::query()
            ->where('public_token', $token)
            ->with(['model:id,name', 'points.attachments'])
            ->firstOrFail();

        $disk = Storage::disk('public');
        $tempDir = storage_path('app/private/tmp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $modelSlug = Str::slug($document->model?->name ?? 'ctq-document') ?: 'ctq-document';
        $zipFileName = "CTQ-Document-{$modelSlug}.zip";
        $zipPath = $tempDir.'/'.Str::random(16).'-'.$zipFileName;

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Gagal membuat arsip ZIP.');
        }

        $added = 0;
        $usedNames = [];

        foreach ($document->points as $point) {
            $pointPrefix = sprintf('Point-%02d-%s', $point->point_number, Str::limit(Str::slug($point->title) ?: 'assessment', 40, ''));

            foreach ($point->attachments as $att) {
                if (! $att->file_path || ! $disk->exists($att->file_path)) {
                    continue;
                }

                $baseName = $att->original_name ?: basename($att->file_path);
                $entryName = "{$pointPrefix}/{$baseName}";

                if (isset($usedNames[$entryName])) {
                    $usedNames[$entryName]++;
                    $info = pathinfo($baseName);
                    $ext = isset($info['extension']) ? '.'.$info['extension'] : '';
                    $entryName = "{$pointPrefix}/{$info['filename']}-{$usedNames[$entryName]}{$ext}";
                } else {
                    $usedNames[$entryName] = 1;
                }

                $zip->addFile($disk->path($att->file_path), $entryName);
                $added++;
            }
        }

        if ($added === 0) {
            $zip->addFromString('README.txt', 'Belum ada dokumen yang diunggah pada CTQ Document ini.');
        }

        $zip->close();

        return response()
            ->download($zipPath, $zipFileName)
            ->deleteFileAfterSend(true);
    }

    public function showLabelBundle(string $token): Response
    {
        [$document, $point, $label, $attachments] = $this->resolveLabelGroup($token);

        $articles = array_values($document->articles ?? []);

        return Inertia::render('CtqDocuments/PublicBundle', [
            'document' => [
                'model_name' => trim($document->model?->name ?? '—').' — '.$label,
                'articles' => $articles,
                'article_label' => $articles !== [] ? implode(', ', $articles) : '—',
                'development_season' => $document->development_season ?: '—',
                'audit_reference_id' => $document->audit_reference_id ?: '—',
                'overall_status' => $document->overall_status,
                'total_files' => $attachments->count(),
                'zip_url' => route('public.ctq-documents.label-zip', ['token' => $token]),
                'points' => [[
                    'id' => $point->getKey(),
                    'point_number' => $point->point_number,
                    'title' => "{$point->title} ({$label})",
                    'criteria' => $point->criteria ?? '',
                    'result' => $point->result,
                    'attachments' => $attachments->map(fn (CtqDocumentAttachment $att): array => [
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
                        'label_zip_url' => route('public.ctq-documents.label-zip', ['token' => $att->public_token]),
                    ])->values()->all(),
                ]],
            ],
        ]);
    }

    public function downloadLabelZip(string $token): BinaryFileResponse
    {
        [$document, $point, $label, $attachments] = $this->resolveLabelGroup($token);

        $disk = Storage::disk('public');
        $tempDir = storage_path('app/private/tmp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $modelSlug = Str::slug($document->model?->name ?? 'ctq') ?: 'ctq';
        $labelSlug = Str::slug($label) ?: 'dokumen';
        $zipFileName = "CTQ-{$modelSlug}-{$labelSlug}.zip";
        $zipPath = $tempDir.'/'.Str::random(16).'-'.$zipFileName;

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Gagal membuat arsip ZIP.');
        }

        $added = 0;
        $usedNames = [];

        foreach ($attachments as $att) {
            if (! $att->file_path || ! $disk->exists($att->file_path)) {
                continue;
            }

            $baseName = $att->original_name ?: basename($att->file_path);
            $entryName = $baseName;

            if (isset($usedNames[$entryName])) {
                $usedNames[$entryName]++;
                $info = pathinfo($baseName);
                $ext = isset($info['extension']) ? '.'.$info['extension'] : '';
                $entryName = "{$info['filename']}-{$usedNames[$entryName]}{$ext}";
            } else {
                $usedNames[$entryName] = 1;
            }

            $zip->addFile($disk->path($att->file_path), $entryName);
            $added++;
        }

        if ($added === 0) {
            $zip->addFromString('README.txt', 'Belum ada dokumen yang tersedia pada label ini.');
        }

        $zip->close();

        return response()
            ->download($zipPath, $zipFileName)
            ->deleteFileAfterSend(true);
    }

    /**
     * @return array{0: CtqDocument, 1: CtqDocumentPoint, 2: string, 3: Collection<int, CtqDocumentAttachment>}
     */
    private function resolveLabelGroup(string $token): array
    {
        $anchor = CtqDocumentAttachment::query()
            ->where('public_token', $token)
            ->with(['point.document.model:id,name', 'point.attachments'])
            ->firstOrFail();

        $point = $anchor->point;
        $document = $point?->document;

        if (! $point || ! $document) {
            abort(404);
        }

        $key = mb_strtolower(trim($anchor->label));
        $attachments = $point->attachments
            ->filter(fn (CtqDocumentAttachment $att): bool => mb_strtolower(trim($att->label)) === $key)
            ->values();

        return [$document, $point, $anchor->label, $attachments];
    }
}
