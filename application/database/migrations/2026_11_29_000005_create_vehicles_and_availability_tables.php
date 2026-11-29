<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('registration_number', 40)->unique();
            $table->string('name_model', 120);
            $table->string('category', 80);
            $table->string('transmission_type', 30)->default('manual');
            $table->unsignedTinyInteger('seating_capacity')->default(4);
            $table->string('status', 30)->default('active')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('vehicle_maintenance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('reason');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 30)->default('scheduled')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'starts_at', 'ends_at']);
        });

        Schema::create('instructor_availability', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instructor_profile_id')->constrained('instructor_profiles')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->date('specific_date')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_available')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['instructor_profile_id', 'day_of_week'], 'inst_avail_profile_dow_idx');
            $table->index(['instructor_profile_id', 'specific_date'], 'inst_avail_profile_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_availability');
        Schema::dropIfExists('vehicle_maintenance');
        Schema::dropIfExists('vehicles');
    }
};
