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
        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 63)->unique();
            $table->string('name', 160);
            $table->string('status', 20)->default('active');
            $table->string('locale', 10);
            $table->string('timezone', 64);
            $table->char('currency', 3);
            $table->string('unit_system', 20);
            $table->string('date_format', 32);
            $table->jsonb('branding')->default('{}');
            $table->jsonb('settings')->default('{}');
            $table->boolean('is_demo')->default(false);
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('active','suspended'))");
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_slug_format CHECK (slug ~ '^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$')");
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_unit_system_check CHECK (unit_system IN ('metric','imperial'))");

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('email', 254);
            $table->string('password');
            $table->string('job_title', 120)->nullable();
            $table->string('status', 20)->default('active');
            $table->boolean('is_platform_admin')->default(false);
            $table->string('locale', 10)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'status']);
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active','inactive'))");
        // Platform admins have no tenant; tenant users must have one.
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_platform_admin_check CHECK ((is_platform_admin AND tenant_id IS NULL) OR (NOT is_platform_admin AND tenant_id IS NOT NULL))');
        // Emails are unique per workspace (case-insensitive); platform admins form their own space.
        DB::statement('CREATE UNIQUE INDEX users_tenant_email_unique ON users (tenant_id, lower(email)) WHERE tenant_id IS NOT NULL AND deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX users_platform_email_unique ON users (lower(email)) WHERE tenant_id IS NULL AND deleted_at IS NULL');

        Rls::enable('users', allowPlatformRows: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('tenants');
    }
};
