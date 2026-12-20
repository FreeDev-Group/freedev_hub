<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 11.6 — engagement follow-up history. `open_mentee_id` equals mentee_id while the alert is not
     * resolved and is null afterwards: the unique index allows one unresolved alert per mentee on SQLite,
     * MySQL and MariaDB alike (NULLs never collide), which makes the monitoring command idempotent.
     */
    public function up(): void
    {
        Schema::create('engagement_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentee_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('open_mentee_id')->nullable()->unique();
            $table->string('status', 24);
            $table->string('state', 16)->default('open');
            $table->json('indicators');
            $table->timestamp('detected_at');
            $table->timestamp('evaluated_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_note')->nullable();
            $table->timestamps();

            $table->index(['mentee_id', 'detected_at']);
            $table->index(['state', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('engagement_alerts');
    }
};
