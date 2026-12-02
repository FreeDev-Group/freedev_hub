<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Account invitations. Additive only: every existing account is marked as activated,
 * so active users keep signing in exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('activated_at')->nullable()->index();
            $table->timestamp('invitation_sent_at')->nullable();
            $table->timestamp('invitation_expires_at')->nullable();
            $table->timestamp('invitation_failed_at')->nullable();
            $table->string('invitation_error')->nullable();
        });

        DB::table('users')->whereNull('activated_at')
            ->update(['activated_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);

        // Same structure as password_reset_tokens (Laravel's database token repository): hashed tokens.
        Schema::create('user_invitation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitation_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['activated_at']);
            $table->dropColumn(['activated_at', 'invitation_sent_at', 'invitation_expires_at', 'invitation_failed_at', 'invitation_error']);
        });
    }
};
