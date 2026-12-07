<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ctq_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('model_id')->unique()->constrained('models')->cascadeOnDelete();
            $table->string('development_season', 100)->nullable();
            $table->string('audit_reference_id', 100)->nullable();
            $table->string('standard_code', 120)->nullable();
            $table->string('audit_gate', 120)->nullable();
            $table->string('overall_status', 20)->default('DRAFT');
            $table->string('public_token', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ctq_document_points', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ctq_document_id')->constrained('ctq_documents')->cascadeOnDelete();
            $table->unsignedInteger('point_number')->default(1);
            $table->string('title');
            $table->text('criteria')->nullable();
            $table->string('result', 16)->default('YES');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['ctq_document_id', 'sort_order', 'point_number'], 'ctq_doc_points_order_idx');
        });

        Schema::create('ctq_document_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ctq_document_point_id')->constrained('ctq_document_points')->cascadeOnDelete();
            $table->string('label');
            $table->string('document_code', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->boolean('is_image')->default(false);
            $table->string('public_token', 64)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ctq_document_point_id', 'sort_order'], 'ctq_doc_attachments_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ctq_document_attachments');
        Schema::dropIfExists('ctq_document_points');
        Schema::dropIfExists('ctq_documents');
    }
};
