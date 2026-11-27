<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skill_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('skill_category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            // Archived skills stay attached to past assessments but cannot be assessed or linked.
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['skill_category_id', 'name']);
        });

        // Append-only: each row is one explicit mentor assessment. The latest row is the current level.
        Schema::create('skill_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentee_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('skill_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('level');
            $table->text('comment');
            $table->string('evidence_url', 2048)->nullable();
            $table->timestamp('assessed_at');
            $table->timestamps();

            $table->index(['mentee_id', 'skill_id', 'assessed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skill_assessments');
        Schema::dropIfExists('skills');
        Schema::dropIfExists('skill_categories');
    }
};
