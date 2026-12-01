<?php

use App\Support\Database\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('email', 254);
            $table->string('name', 160)->nullable();
            $table->string('job_title', 120)->nullable();
            // Role assignments to apply on acceptance: [{role_id, organization_id}]
            $table->jsonb('roles')->default('[]');
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement('CREATE INDEX user_invitations_pending ON user_invitations (tenant_id, lower(email)) WHERE accepted_at IS NULL AND revoked_at IS NULL');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'user_id']);
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('device_hash', 64)->nullable();
            $table->index(['tokenable_id', 'device_hash']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Hashes of devices this user has signed in from (for new-device alerts).
            $table->jsonb('known_devices')->default('[]');
            $table->timestampTz('password_changed_at')->nullable();
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 80);
            $table->string('title', 255);
            $table->text('body')->nullable();
            $table->string('link', 500)->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'user_id', 'read_at']);
        });

        Schema::create('files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('disk', 40);
            $table->string('path', 500);
            $table->string('category', 40);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->unsignedInteger('version')->default(1);
            $table->uuid('previous_version_id')->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'category', 'created_at']);
        });

        Schema::table('files', fn (Blueprint $table) => $table->foreign('previous_version_id')->references('id')->on('files')->nullOnDelete());

        Rls::enable('user_invitations');
        Rls::enable('password_reset_tokens');
        Rls::enable('user_notifications');
        Rls::enable('files');
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
        Schema::dropIfExists('user_notifications');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['known_devices', 'password_changed_at']));
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropIndex(['tokenable_id', 'device_hash']);
            $table->dropColumn(['ip_address', 'user_agent', 'device_hash']);
        });
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('user_invitations');
    }
};
