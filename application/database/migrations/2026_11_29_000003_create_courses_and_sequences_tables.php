<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequence_counters', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->unsignedBigInteger('last_value')->default(0);
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->string('category', 80);
            $table->string('transmission_type', 30)->default('manual');
            $table->decimal('base_fee', 10, 2);
            $table->unsignedSmallInteger('validity_days')->default(30);
            $table->boolean('simulator_supported')->default(true);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('course_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('component_type', 30);
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('required_sessions')->default(0);
            $table->unsignedInteger('required_minutes')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['course_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_components');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('sequence_counters');
    }
};
