<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per submission attempt; never updated after a review (history).
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->morphs('submittable');
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->timestamp('submitted_at');
            $table->timestamps();
        });

        Schema::create('submission_evidences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('url', 2048)->nullable();
            $table->string('disk', 20)->nullable();
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamps();
        });

        // Exactly one decision per submission.
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 30);
            $table->text('feedback')->nullable();
            $table->timestamp('reviewed_at');
            $table->timestamps();
        });

        foreach (['tasks', 'training_assignments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('validated_at')->nullable();
                $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['tasks', 'training_assignments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('validated_by');
                $table->dropColumn('validated_at');
            });
        }

        Schema::dropIfExists('reviews');
        Schema::dropIfExists('submission_evidences');
        Schema::dropIfExists('submissions');
    }
};
