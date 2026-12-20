<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 11.4 / 11.5 — mentorship meetings, reports and follow-up actions. Meetings are never deleted
     * (meeting_changes keeps every reschedule and cancellation). `provider` / `provider_reference` leave
     * room for a video-conferencing integration (e.g. BigBlueButton) without schema changes.
     */
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizer_id')->constrained('users');
            $table->string('type', 32);
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->text('agenda')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('timezone', 64);
            $table->string('location', 255)->nullable();
            $table->string('meeting_url', 2048)->nullable();
            $table->string('provider', 32)->default('external');
            $table->string('provider_reference', 191)->nullable();
            $table->string('status', 16)->default('scheduled');
            $table->unsignedInteger('reschedule_count')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
            $table->index('starts_at');
        });

        Schema::create('meeting_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('attendance', 16)->nullable();
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id']);
            $table->index(['user_id', 'attendance']);
        });

        Schema::create('meeting_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16);
            $table->dateTime('previous_starts_at')->nullable();
            $table->dateTime('previous_ends_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('meeting_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users');
            $table->string('status', 16)->default('draft');
            $table->text('summary')->nullable();
            $table->text('challenges')->nullable();
            $table->text('progress_observations')->nullable();
            $table->text('mentor_feedback')->nullable();
            $table->text('decisions')->nullable();
            $table->text('recommendations')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        // Private mentor notes: separate table, encrypted, readable by their author only.
        Schema::create('meeting_private_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->unique(['meeting_id', 'author_id']);
        });

        Schema::create('meeting_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('disk', 32);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 127)->nullable();
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });

        Schema::create('meeting_action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_id')->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('development_goal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['assignee_id', 'status']);
            $table->index(['status', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_action_items');
        Schema::dropIfExists('meeting_attachments');
        Schema::dropIfExists('meeting_private_notes');
        Schema::dropIfExists('meeting_reports');
        Schema::dropIfExists('meeting_changes');
        Schema::dropIfExists('meeting_participants');
        Schema::dropIfExists('meetings');
    }
};
