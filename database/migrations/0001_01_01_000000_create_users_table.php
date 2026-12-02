<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('is_password_temporary')->default(false);   // handed to them by someone else: they choose their own at sign-in (RequireOwnPassword)
            $table->timestampTz('mfa_enabled_at')->nullable();
            $table->text('mfa_secret')->nullable();                  // encrypted; the authenticator app's key
            $table->text('mfa_recovery_codes')->nullable();          // JSON: SHA-256 of each unused recovery code
            $table->bigInteger('mfa_last_used_step')->nullable();    // last accepted 30-second step: a code works once
            $table->timestampTz('last_login_at')->nullable();
            $table->auditColumns();
        });

        // One account per address, whatever its letter case.
        DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (lower(email))');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
