<?php

use App\Support\Database\Stamps;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('is_password_temporary')->default(false)->comment('handed to them by someone else: they choose their own at sign-in (RequireOwnPassword)');
            $table->timestampTz('mfa_enabled_at')->nullable();
            $table->text('mfa_secret')->nullable()->comment('encrypted; the authenticator app\'s key');
            $table->text('mfa_recovery_codes')->nullable()->comment('JSON: SHA-256 of each unused recovery code');
            $table->bigInteger('mfa_last_used_step')->nullable()->comment('last accepted 30-second step: a code works once');
            $table->timestampTz('last_login_at')->nullable();
            $table->auditColumns();

            $table->comment('People who sign in: clinic staff, providers and platform staff. One user can work for several organizations.');
        });

        // One account per address, whatever its letter case.
        DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (lower(email))');

        // A login is never deleted: someone who leaves loses their clinic link (organization_user.is_active).
        // It keeps every "who did it" (created_by_user_id, approved_by_user_id …) pointing at a real person,
        // and it is why those foreign keys need no index of their own: nothing ever checks them on delete.
        DB::statement('REVOKE DELETE, TRUNCATE ON users FROM '.RowLevelSecurity::RUNTIME_ROLE);
        Stamps::on('users');
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
