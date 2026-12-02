<?php

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Models\PlatformStaff;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * A real server for The Wise Mind Group's trial: the plans, the platform owner (asked for their email),
 * and the clinic ready to use (WiseMindClinicSeeder), with no made-up data. Every password is temporary,
 * printed once: each person chooses their own at first sign-in.
 *
 *   php artisan migrate --force && php artisan db:seed --class=TrialServerSeeder --force
 */
class TrialServerSeeder extends Seeder
{
    public function run(): void
    {
        $email = Str::lower(trim((string) $this->command->ask('Your email, to sign in to the platform console')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('That is not an email address.');
        }
        $password = Str::password(16, symbols: false);
        $owner = User::create(['name' => 'Platform Owner', 'email' => $email, 'password' => $password, 'email_verified_at' => now(), 'is_password_temporary' => true]);
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);
        $this->command?->info("Platform console: {$email} / {$password} (temporary: choose your own at first sign-in)");

        $this->call(WiseMindClinicSeeder::class);
    }
}
