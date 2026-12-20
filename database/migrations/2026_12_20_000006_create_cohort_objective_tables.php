<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 11.7 — collective cohort objectives referencing existing skills, training, learning paths
     * and projects; progress is computed from the cohort's mentees on read.
     */
    public function up(): void
    {
        Schema::create('cohort_objectives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->text('expected_achievements')->nullable();
            $table->string('status', 16)->default('active');
            $table->date('due_on')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['cohort_id', 'status']);
        });

        Schema::create('cohort_objective_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_objective_id')->constrained()->cascadeOnDelete();
            $table->string('item_type', 32);
            $table->unsignedBigInteger('item_id');
            $table->unsignedTinyInteger('target_level')->nullable();
            $table->timestamps();

            $table->unique(['cohort_objective_id', 'item_type', 'item_id'], 'objective_item_unique');
        });

        Schema::create('cohort_objective_mentor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_objective_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['cohort_objective_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_objective_mentor');
        Schema::dropIfExists('cohort_objective_items');
        Schema::dropIfExists('cohort_objectives');
    }
};
