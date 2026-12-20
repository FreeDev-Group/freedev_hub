<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 11.3 — individual development plans. Items reference existing goals, skills, training,
     * learning paths, tasks and projects by type and id (nothing is copied); progress is computed on read.
     */
    public function up(): void
    {
        Schema::create('development_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('initial_assessment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('status', 16)->default('draft');
            $table->text('short_term_objectives')->nullable();
            $table->text('long_term_objectives')->nullable();
            $table->text('success_criteria')->nullable();
            $table->text('recommendations')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('target_on')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closing_note')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['mentee_id', 'status']);
            $table->index('status');
        });

        Schema::create('development_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('development_plan_id')->constrained()->cascadeOnDelete();
            $table->string('item_type', 32);
            $table->unsignedBigInteger('item_id');
            $table->unsignedTinyInteger('target_level')->nullable();
            $table->date('target_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['development_plan_id', 'item_type', 'item_id'], 'plan_item_unique');
            $table->index(['item_type', 'item_id']);
        });

        Schema::create('development_plan_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('development_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users');
            $table->string('kind', 16);
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('development_plan_notes');
        Schema::dropIfExists('development_plan_items');
        Schema::dropIfExists('development_plans');
    }
};
