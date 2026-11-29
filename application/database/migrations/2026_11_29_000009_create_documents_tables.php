<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 150);
            $table->string('document_type', 60)->index();
            $table->string('paper_size', 10)->default('a4');
            $table->string('orientation', 15)->default('portrait');
            $table->unsignedSmallInteger('current_version')->default(1);
            $table->string('header_text', 255)->nullable();
            $table->string('footer_text', 255)->nullable();
            $table->text('body_intro')->nullable();
            $table->json('layout_config')->nullable();
            $table->date('effective_date');
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('document_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_template_id')->constrained('document_templates')->restrictOnDelete();
            $table->unsignedSmallInteger('version_number');
            $table->string('name', 150);
            $table->string('paper_size', 10);
            $table->string('orientation', 15);
            $table->string('header_text', 255)->nullable();
            $table->string('footer_text', 255)->nullable();
            $table->text('body_intro')->nullable();
            $table->json('layout_config')->nullable();
            $table->date('effective_date');
            $table->text('change_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['document_template_id', 'version_number'], 'doc_template_version_unique');
        });

        Schema::create('issued_documents', function (Blueprint $table) {
            $table->id();
            $table->string('document_number', 32)->unique();
            $table->string('document_type', 60)->index();
            $table->unsignedSmallInteger('version_number')->default(1);
            $table->foreignId('document_template_id')->constrained('document_templates')->restrictOnDelete();
            $table->foreignId('template_version_id')->constrained('document_template_versions')->restrictOnDelete();
            $table->unsignedSmallInteger('template_version_number');
            $table->foreignId('student_profile_id')->constrained('student_profiles')->restrictOnDelete();
            $table->foreignId('course_enrollment_id')->constrained('course_enrollments')->restrictOnDelete();
            $table->string('source_type', 120)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('paper_size', 10);
            $table->string('orientation', 15);
            $table->json('snapshot_data');
            $table->string('storage_path', 255);
            $table->foreignId('replaces_document_id')->nullable()->constrained('issued_documents')->nullOnDelete();
            $table->text('reissue_reason')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->index();
            $table->timestamps();

            $table->index(['course_enrollment_id', 'document_type'], 'issued_doc_enrollment_type_idx');
        });

        Schema::create('certificate_records', function (Blueprint $table) {
            $table->id();
            $table->string('certificate_number', 32)->unique();
            $table->foreignId('issued_document_id')->constrained('issued_documents')->restrictOnDelete();
            $table->foreignId('course_enrollment_id')->constrained('course_enrollments')->restrictOnDelete();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->restrictOnDelete();
            $table->foreignId('template_version_id')->constrained('document_template_versions')->restrictOnDelete();
            $table->timestamp('completion_validated_at');
            $table->json('completion_evidence_snapshot');
            $table->boolean('is_reissue')->default(false);
            $table->foreignId('replaces_certificate_id')->nullable()->constrained('certificate_records')->nullOnDelete();
            $table->text('reissue_reason')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_records');
        Schema::dropIfExists('issued_documents');
        Schema::dropIfExists('document_template_versions');
        Schema::dropIfExists('document_templates');
    }
};
