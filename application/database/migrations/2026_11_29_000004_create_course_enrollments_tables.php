<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('registration_number', 32)->unique();
            $table->foreignId('student_profile_id')->constrained('student_profiles')->restrictOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();

            // Immutable course snapshot at enrollment
            $table->string('course_code_snapshot', 40);
            $table->string('course_name_snapshot', 150);
            $table->string('category_snapshot', 80);
            $table->string('transmission_type_snapshot', 30);
            $table->decimal('fee_snapshot', 10, 2);
            $table->unsignedSmallInteger('validity_days_snapshot')->default(30);

            // Simulator applicability & lifecycle
            $table->boolean('simulator_included')->default(false);
            $table->string('status', 32)->default('pending_commencement')->index();
            $table->timestamp('enrolled_at');
            $table->date('commencement_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->timestamp('expired_at')->nullable();

            $table->foreignId('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['student_profile_id', 'status']);
        });

        Schema::create('enrollment_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_enrollment_id')->constrained('course_enrollments')->cascadeOnDelete();
            $table->unsignedBigInteger('source_component_id')->nullable();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('component_type', 30);
            $table->boolean('is_applicable')->default(true);
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('required_sessions')->default(0);
            $table->unsignedInteger('required_minutes')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['course_enrollment_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_components');
        Schema::dropIfExists('course_enrollments');
    }
};
