<?php

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Models\PlatformStaff;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * A real server for The Wise Mind Group's trial: the plans, the platform owner (PLATFORM_OWNER_EMAIL),
 * and the clinic ready to use (WiseMindClinicSeeder), with no made-up data. Every password is temporary,
 * printed once: each person chooses their own at first sign-in.
 *
 *   php artisan migrate --force && php artisan db:seed --class=TrialServerSeeder --force
 */
class TrialServerSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('PLATFORM_OWNER_EMAIL') ?: throw new \RuntimeException('Set PLATFORM_OWNER_EMAIL: who runs the platform console.');
        $password = Str::password(16, symbols: false);
        $owner = User::create(['name' => 'Platform Owner', 'email' => $email, 'password' => $password, 'email_verified_at' => now(), 'is_password_temporary' => true]);
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);
        $this->command?->info("Platform console: {$email} / {$password} (temporary: choose your own at first sign-in)");

        $this->call(WiseMindClinicSeeder::class);
    }
}
