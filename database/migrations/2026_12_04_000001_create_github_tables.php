<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repositories', function (Blueprint $table) {
            $table->unsignedBigInteger('github_id')->nullable()->after('full_name');
            $table->unsignedBigInteger('installation_id')->nullable()->after('github_id');
            $table->string('default_branch', 255)->nullable()->after('installation_id');
            $table->boolean('is_private')->nullable()->after('default_branch');
            $table->string('sync_status', 20)->nullable()->after('is_private');
            $table->string('sync_error', 500)->nullable()->after('sync_status');
            $table->timestamp('last_synced_at')->nullable()->after('sync_error');

            $table->index('full_name');
        });

        // Verified identity: obtained through GitHub's OAuth user authorization; tokens are never stored.
        Schema::create('github_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('github_id')->unique();
            $table->string('login', 100);
            $table->timestamp('verified_at');
            $table->timestamps();
        });

        // Informational activity only: never linked to tasks, reviews or assessments.
        Schema::create('github_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('external_id', 100);
            $table->unsignedInteger('number')->nullable();
            $table->unsignedBigInteger('actor_github_id')->nullable();
            $table->string('actor_login', 100)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('state', 30)->nullable();
            $table->string('url', 500)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['repository_id', 'type', 'external_id']);
            $table->index(['repository_id', 'occurred_at']);
            $table->index('actor_github_id');
        });

        Schema::create('github_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->nullable()->constrained()->nullOnDelete();
            $table->string('repository_name', 200);
            $table->string('trigger', 20);
            $table->string('status', 20);
            $table->json('counts')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();

            $table->index('started_at');
        });

        // Webhook delivery ids, for replay and duplicate protection.
        Schema::create('github_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('delivery_id', 100)->unique();
            $table->string('event', 50);
            $table->string('action', 50)->nullable();
            $table->timestamp('received_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('github_webhook_deliveries');
        Schema::dropIfExists('github_sync_runs');
        Schema::dropIfExists('github_activities');
        Schema::dropIfExists('github_accounts');

        Schema::table('repositories', function (Blueprint $table) {
            $table->dropIndex(['full_name']);
            $table->dropColumn(['github_id', 'installation_id', 'default_branch', 'is_private', 'sync_status', 'sync_error', 'last_synced_at']);
        });
    }
};
