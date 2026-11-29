<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_session_id')->unique()->constrained('training_sessions')->restrictOnDelete();
            $table->foreignId('course_enrollment_id')->constrained('course_enrollments')->restrictOnDelete();
            $table->foreignId('enrollment_component_id')->constrained('enrollment_components')->restrictOnDelete();
            $table->foreignId('instructor_profile_id')->constrained('instructor_profiles')->restrictOnDelete();

            $table->string('status', 30)->index();
            $table->unsignedSmallInteger('actual_duration_minutes')->default(0);
            $table->text('remarks')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->foreignId('last_corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_corrected_at')->nullable();
            $table->timestamps();

            $table->index(['course_enrollment_id', 'enrollment_component_id'], 'attendance_enrollment_component_idx');
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_attendance_id')->constrained('session_attendance')->restrictOnDelete();
            $table->string('previous_status', 30);
            $table->string('new_status', 30);
            $table->unsignedSmallInteger('previous_duration_minutes');
            $table->unsignedSmallInteger('new_duration_minutes');
            $table->text('reason');
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->boolean('validity_review_required')->default(false)->after('expired_at');
            $table->timestamp('completed_at')->nullable()->after('validity_review_required');
            $table->foreignId('completion_validated_by')->nullable()->after('completed_at')->constrained('users')->nullOnDelete();
            $table->json('completion_evidence')->nullable()->after('completion_validated_by');
        });
    }

    public function down(): void
    {
        Schema::table('course_enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('completion_validated_by');
            $table->dropColumn(['validity_review_required', 'completed_at', 'completion_evidence']);
        });

        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('session_attendance');
    }
};
