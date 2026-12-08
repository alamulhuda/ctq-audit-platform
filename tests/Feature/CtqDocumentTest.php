<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\CtqDocument;
use App\Models\CtqDocumentPoint;
use App\Models\Model as ProductionModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CtqDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_role_can_manage_ctq_documents_and_cannot_access_other_admin_routes(): void
    {
        Storage::fake('public');

        $docManager = User::factory()->create([
            'role' => UserRole::Document,
            'is_active' => true,
        ]);

        $model = ProductionModel::query()->create([
            'name' => 'DURAMO SL2 MW',
            'is_active' => true,
        ]);

        // Document manager ditolak di halaman admin lain
        $this->actingAs($docManager)
            ->get('/admin/users')
            ->assertForbidden();

        // Bisa buat CTQ Document
        $this->actingAs($docManager)
            ->post('/admin/ctq-documents', [
                'model_id' => $model->id,
                'articles' => ['IH8912', 'IH8913'],
                'development_season' => 'SS27 / FW27',
                'audit_reference_id' => 'PWI-CTQ-2026-0884',
                'overall_status' => CtqDocument::STATUS_PASSED,
            ])
            ->assertRedirect();

        $document = CtqDocument::query()->where('model_id', $model->id)->firstOrFail();
        $this->assertSame(['IH8912', 'IH8913'], $document->articles);

        // Bisa tambah Assessment Point
        $this->actingAs($docManager)
            ->post("/admin/ctq-documents/{$document->id}/points", [
                'point_number' => 1,
                'title' => 'CTQ Process Adherence',
                'criteria' => 'Is there a general reviewing practice in place?',
                'result' => CtqDocumentPoint::RESULT_YES,
            ])
            ->assertRedirect();

        $point = $document->points()->firstOrFail();

        // Bisa upload evidence PDF
        $file = UploadedFile::fake()->create('SOP-SCPR.pdf', 120, 'application/pdf');
        $this->actingAs($docManager)
            ->post("/admin/ctq-document-points/{$point->id}/attachments", [
                'label' => 'Document Procedure SCPR',
                'document_code' => 'SOP-QPP-13-F01-A',
                'description' => 'SOP standar prosedur SCPR',
                'file' => $file,
            ])
            ->assertRedirect();

        $attachment = $point->attachments()->firstOrFail();
        $this->assertFalse($attachment->is_image);
        Storage::disk('public')->assertExists($attachment->file_path);

        // Bisa upload beberapa dokumen sekaligus dalam 1 label
        $file1 = UploadedFile::fake()->create('CS1-SUMMARY.xlsx', 80, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $file2 = UploadedFile::fake()->create('CS3-SUMMARY.xlsx', 90, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->actingAs($docManager)
            ->post("/admin/ctq-document-points/{$point->id}/attachments", [
                'label' => 'Summary CS1 & CS3 Meeting',
                'files' => [$file1, $file2],
            ])
            ->assertRedirect();

        $this->assertSame(
            2,
            $point->attachments()->where('label', 'Summary CS1 & CS3 Meeting')->count()
        );

        // Bisa rename 1 grup label sekaligus
        $this->actingAs($docManager)
            ->put("/admin/ctq-document-points/{$point->id}/labels", [
                'old_label' => 'Summary CS1 & CS3 Meeting',
                'label' => 'Summary CS1 & CS3 Updated',
                'document_code' => 'MOM-CS1-CS3',
            ])
            ->assertRedirect();

        $this->assertSame(
            2,
            $point->attachments()->where('label', 'Summary CS1 & CS3 Updated')->count()
        );

        // Bisa buka portal CTQ Document & Dashboard CTQ (read-only)
        $this->actingAs($docManager)
            ->get("/ctq-documents/{$model->id}")
            ->assertOk();

        $this->actingAs($docManager)
            ->get('/')
            ->assertOk();

        $this->actingAs($docManager)
            ->get("/dashboard?model_id={$model->id}")
            ->assertOk();

        // Hapus attachment ikut menghapus file fisik
        $filePath = $attachment->file_path;
        $this->actingAs($docManager)
            ->delete("/admin/ctq-document-attachments/{$attachment->id}")
            ->assertRedirect();

        Storage::disk('public')->assertMissing($filePath);
    }

    public function test_auditor_module_and_model_restrictions_are_enforced(): void
    {
        $modelA = ProductionModel::query()->create(['name' => 'MODEL A', 'is_active' => true]);
        $modelB = ProductionModel::query()->create(['name' => 'MODEL B', 'is_active' => true]);

        CtqDocument::query()->create(['model_id' => $modelA->id, 'overall_status' => 'PASSED']);
        CtqDocument::query()->create(['model_id' => $modelB->id, 'overall_status' => 'PASSED']);

        // Auditor hanya boleh CTQ Document + dibatasi ke Model A saja
        $docOnlyAuditor = User::factory()->create([
            'role' => UserRole::Auditor,
            'is_active' => true,
            'can_access_dashboard' => false,
            'can_access_documents' => true,
        ]);
        $docOnlyAuditor->models()->sync([$modelA->id]);

        $this->assertSame('ctq-documents.index', $docOnlyAuditor->homeRouteName());

        $this->actingAs($docOnlyAuditor)
            ->get('/')
            ->assertRedirect(route('ctq-documents.index'));

        $this->actingAs($docOnlyAuditor)
            ->get("/ctq-documents/{$modelA->id}")
            ->assertOk();

        $this->actingAs($docOnlyAuditor)
            ->get("/ctq-documents/{$modelB->id}")
            ->assertForbidden();

        // Auditor hanya boleh Dashboard + dibatasi ke Model A saja
        $dashOnlyAuditor = User::factory()->create([
            'role' => UserRole::Auditor,
            'is_active' => true,
            'can_access_dashboard' => true,
            'can_access_documents' => false,
        ]);
        $dashOnlyAuditor->models()->sync([$modelA->id]);

        $this->actingAs($dashOnlyAuditor)
            ->get('/ctq-documents')
            ->assertForbidden();

        $this->actingAs($dashOnlyAuditor)
            ->get("/dashboard?model_id={$modelA->id}")
            ->assertOk();

        $this->actingAs($dashOnlyAuditor)
            ->get("/dashboard?model_id={$modelB->id}")
            ->assertForbidden();
    }

    public function test_roving_cannot_access_ctq_document_admin_or_portal(): void
    {
        $roving = User::factory()->create([
            'role' => UserRole::Roving,
            'is_active' => true,
        ]);

        $this->actingAs($roving)->get('/admin/ctq-documents')->assertForbidden();
        $this->actingAs($roving)->get('/ctq-documents')->assertForbidden();
    }

    public function test_public_qr_file_and_global_zip_downloads_work_without_login(): void
    {
        Storage::fake('public');

        $model = ProductionModel::query()->create(['name' => 'TAEKWONDO MEI', 'is_active' => true]);
        $document = CtqDocument::query()->create([
            'model_id' => $model->id,
            'development_season' => 'SS27',
            'audit_reference_id' => 'PWI-CTQ-2026-0001',
            'overall_status' => 'PASSED',
        ]);

        $point = $document->points()->create([
            'point_number' => 1,
            'title' => 'SCPR Process Adherence',
            'result' => 'YES',
        ]);

        $storedPath = "ctq-documents/{$document->id}/tracking.pdf";
        Storage::disk('public')->put($storedPath, '%PDF-1.4 dummy content');

        $attachment = $point->attachments()->create([
            'label' => 'Tracking Plan SCPR',
            'file_path' => $storedPath,
            'original_name' => 'Tracking_Plan.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 22,
            'is_image' => false,
        ]);

        // Tanpa login: download 1 file via QR token
        $this->get("/d/f/{$attachment->public_token}")
            ->assertOk()
            ->assertDownload('Tracking_Plan.pdf');

        // Token tidak valid -> 404
        $this->get('/d/f/invalid-token-123')->assertNotFound();

        // Tanpa login: halaman QR per-label & unduh ZIP per-label
        $this->get("/d/l/{$attachment->public_token}")->assertOk();
        $labelZipResponse = $this->get("/d/l/{$attachment->public_token}/zip");
        $labelZipResponse->assertOk();

        $labelZip = new ZipArchive;
        $this->assertTrue($labelZip->open($labelZipResponse->baseResponse->getFile()->getPathname()) === true);
        $this->assertSame(1, $labelZip->numFiles);
        $labelZip->close();

        // Tanpa login: halaman QR Global mobile
        $this->get("/d/m/{$document->public_token}")->assertOk();

        // Tanpa login: unduh semua dokumen (.zip)
        $zipResponse = $this->get("/d/m/{$document->public_token}/zip");
        $zipResponse->assertOk();

        $downloadedZip = $zipResponse->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($downloadedZip) === true);
        $this->assertSame(1, $zip->numFiles);
        $this->assertStringContainsString('Tracking_Plan.pdf', (string) $zip->getNameIndex(0));
        $zip->close();
    }

    public function test_admin_can_update_metadata_regenerate_token_edit_and_delete_points_and_documents(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $model = ProductionModel::query()->create(['name' => 'GALAXY 8 M', 'is_active' => true]);

        // Buat dokumen
        $this->actingAs($admin)
            ->post('/admin/ctq-documents', [
                'model_id' => $model->id,
                'articles' => ['GX001'],
                'development_season' => 'SS27',
                'audit_reference_id' => 'AUD-01',
                'overall_status' => CtqDocument::STATUS_DRAFT,
            ])
            ->assertRedirect();

        // Model sama tidak boleh dibuat 2x (1 model = 1 dokumen)
        $this->actingAs($admin)
            ->post('/admin/ctq-documents', [
                'model_id' => $model->id,
                'overall_status' => CtqDocument::STATUS_DRAFT,
            ])
            ->assertSessionHasErrors('model_id');

        $document = CtqDocument::query()->where('model_id', $model->id)->firstOrFail();

        // Update metadata & article tags
        $this->actingAs($admin)
            ->put("/admin/ctq-documents/{$document->id}", [
                'articles' => ['GX001', 'GX002'],
                'development_season' => 'FW27',
                'audit_reference_id' => 'AUD-02',
                'overall_status' => CtqDocument::STATUS_PASSED,
            ])
            ->assertRedirect();

        $document->refresh();
        $this->assertSame(['GX001', 'GX002'], $document->articles);
        $this->assertSame('FW27', $document->development_season);
        $this->assertSame(CtqDocument::STATUS_PASSED, $document->overall_status);

        // Reset token QR Global: token lama 404, token baru 200
        $oldToken = $document->public_token;
        $this->actingAs($admin)
            ->post("/admin/ctq-documents/{$document->id}/regenerate-token")
            ->assertRedirect();

        $document->refresh();
        $this->assertNotSame($oldToken, $document->public_token);
        $this->get("/d/m/{$oldToken}")->assertNotFound();
        $this->get("/d/m/{$document->public_token}")->assertOk();

        // Tambah & edit Assessment Point
        $this->actingAs($admin)
            ->post("/admin/ctq-documents/{$document->id}/points", [
                'point_number' => 1,
                'title' => 'Point Awal',
                'criteria' => 'Kriteria awal',
                'result' => CtqDocumentPoint::RESULT_YES,
            ])
            ->assertRedirect();

        $point = $document->points()->firstOrFail();

        $this->actingAs($admin)
            ->put("/admin/ctq-document-points/{$point->id}", [
                'point_number' => 1,
                'title' => 'Point Revisi',
                'criteria' => 'Kriteria revisi',
                'result' => CtqDocumentPoint::RESULT_NO,
            ])
            ->assertRedirect();

        $point->refresh();
        $this->assertSame('Point Revisi', $point->title);
        $this->assertSame(CtqDocumentPoint::RESULT_NO, $point->result);

        // Upload file ke point lalu hapus dokumen utama -> file fisik ikut terhapus
        $file = UploadedFile::fake()->create('Handover.pdf', 50, 'application/pdf');
        $this->actingAs($admin)
            ->post("/admin/ctq-document-points/{$point->id}/attachments", [
                'label' => 'Approval Handover',
                'files' => [$file],
            ])
            ->assertRedirect();

        $attachment = $point->attachments()->firstOrFail();
        $storedPath = $attachment->file_path;
        Storage::disk('public')->assertExists($storedPath);

        $this->actingAs($admin)
            ->delete("/admin/ctq-documents/{$document->id}")
            ->assertRedirect(route('admin.ctq-documents.index'));

        $this->assertDatabaseMissing('ctq_documents', ['id' => $document->id]);
        Storage::disk('public')->assertMissing($storedPath);
    }
}
