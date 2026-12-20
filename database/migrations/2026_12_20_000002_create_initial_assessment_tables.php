<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 11.2 — initial competency assessments. Criteria are configurable and may point to a catalog
     * skill; criterion names are snapshotted per score so later edits never change history. Publishing
     * records skill levels in the existing skill_assessments history (linked back through
     * initial_assessment_id).
     */
    public function up(): void
    {
        Schema::create('assessment_criteria', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->text('description')->nullable();
            $table->foreignId('skill_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('initial_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assessor_id')->constrained('users');
            $table->string('status', 16)->default('draft');
            $table->date('assessed_on');
            $table->text('learning_objectives')->nullable();
            $table->text('summary')->nullable();
            $table->text('recommendations')->nullable();
            $table->string('evidence_url', 2048)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['mentee_id', 'status']);
        });

        Schema::create('initial_assessment_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('initial_assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_criterion_id')->nullable()->constrained('assessment_criteria')->nullOnDelete();
            $table->foreignId('skill_id')->nullable()->constrained()->nullOnDelete();
            $table->string('criterion_name', 160);
            $table->unsignedTinyInteger('level')->nullable();
            $table->text('comment')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['initial_assessment_id', 'assessment_criterion_id'], 'initial_score_criterion_unique');
            $table->unique(['initial_assessment_id', 'skill_id'], 'initial_score_skill_unique');
        });

        Schema::table('skill_assessments', function (Blueprint $table) {
            $table->foreignId('initial_assessment_id')->nullable()->after('evidence_url')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('skill_assessments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('initial_assessment_id');
        });
        Schema::dropIfExists('initial_assessment_scores');
        Schema::dropIfExists('initial_assessments');
        Schema::dropIfExists('assessment_criteria');
    }
};
