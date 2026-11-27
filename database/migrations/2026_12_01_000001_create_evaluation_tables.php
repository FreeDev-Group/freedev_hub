<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Weights are whole percentages; a template's weights total 100.
        Schema::create('evaluation_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_template_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('weight');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        // One evaluation per mentee and project; template name and criteria are snapshotted.
        Schema::create('project_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('mentee_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('evaluation_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('template_name');
            $table->string('status', 20)->default('draft')->index();
            $table->decimal('final_score', 5, 2)->nullable();
            $table->text('strengths')->nullable();
            $table->text('weaknesses')->nullable();
            $table->text('recommendations')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'mentee_id']);
            $table->index(['mentee_id', 'status']);
        });

        Schema::create('project_evaluation_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('evaluation_criterion_id')->nullable()->constrained('evaluation_criteria')->nullOnDelete();
            $table->string('criterion_name');
            $table->unsignedTinyInteger('weight');
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedTinyInteger('score')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        // Pedagogical closure: requires every participating mentee to have a published evaluation.
        Schema::table('projects', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn('closed_at');
        });
        Schema::dropIfExists('project_evaluation_scores');
        Schema::dropIfExists('project_evaluations');
        Schema::dropIfExists('evaluation_criteria');
        Schema::dropIfExists('evaluation_templates');
    }
};
