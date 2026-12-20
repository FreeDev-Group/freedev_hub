<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 11.1 — mentee onboarding. The checklist is configurable (onboarding_steps); each mentee has
     * one onboarding record and recorded step completions. Existing mentees are backfilled as completed
     * (flagged `backfilled`) so they are neither reminded nor counted in onboarding statistics.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('timezone', 64)->nullable()->after('locale');
        });

        Schema::create('onboarding_steps', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->nullable()->unique();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('mode', 16);
            $table->string('check_key', 32)->nullable()->unique();
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mentee_onboardings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentee_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('requires_github')->default(false);
            $table->timestamp('started_at');
            $table->date('due_on')->nullable();
            $table->timestamp('completed_at')->nullable()->index();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('approval_note')->nullable();
            $table->boolean('backfilled')->default(false);
            $table->timestamps();
        });

        Schema::create('onboarding_step_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentee_onboarding_id')->constrained()->cascadeOnDelete();
            $table->foreignId('onboarding_step_id')->constrained()->cascadeOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique(['mentee_onboarding_id', 'onboarding_step_id'], 'onboarding_completion_unique');
        });

        $menteeIds = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'mentee')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->pluck('model_has_roles.model_id');

        $now = now();
        foreach ($menteeIds->chunk(500) as $chunk) {
            DB::table('mentee_onboardings')->insert($chunk->map(fn ($id) => [
                'mentee_id' => $id, 'requires_github' => false, 'started_at' => $now, 'due_on' => null,
                'completed_at' => $now, 'backfilled' => true, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_step_completions');
        Schema::dropIfExists('mentee_onboardings');
        Schema::dropIfExists('onboarding_steps');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('timezone'));
    }
};
