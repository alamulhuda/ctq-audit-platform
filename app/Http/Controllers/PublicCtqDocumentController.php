<?php

namespace App\Http\Controllers;

use App\Models\CtqDocument;
use App\Models\CtqDocumentAttachment;
use App\Models\CtqDocumentPoint;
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

        return Inertia::render('CtqDocuments/PublicBundle', [
            'document' => [
                'model_name' => trim($document->model?->name ?? '—'),
                'development_season' => $document->development_season ?: '—',
                'audit_reference_id' => $document->audit_reference_id ?: '—',
                'standard_code' => $document->standard_code ?: 'PW/QPP-13/F-01 Rev.A',
                'overall_status' => $document->overall_status,
                'total_files' => $totalFiles,
                'zip_url' => route('public.ctq-documents.zip', ['token' => $document->public_token]),
                'points' => $document->points->map(fn (CtqDocumentPoint $point): array => [
                    'id' => $point->getKey(),
                    'point_number' => $point->point_number,
                    'title' => $point->title,
                    'result' => $point->result,
                    'attachments' => $point->attachments->map(fn (CtqDocumentAttachment $att): array => [
                        'id' => $att->getKey(),
                        'label' => $att->label,
                        'document_code' => $att->document_code,
                        'original_name' => $att->original_name,
                        'extension' => $att->fileExtension(),
                        'human_size' => $att->humanFileSize(),
                        'is_image' => (bool) $att->is_image,
                        'download_url' => route('public.ctq-documents.file', ['token' => $att->public_token]),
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
            $zip->addFromString('README.txt', 'Belum ada file evidence yang diunggah pada CTQ Document ini.');
        }

        $zip->close();

        return response()
            ->download($zipPath, $zipFileName)
            ->deleteFileAfterSend(true);
    }
}
