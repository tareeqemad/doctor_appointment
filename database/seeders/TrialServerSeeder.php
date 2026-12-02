<?php

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Models\PlatformStaff;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * A real server for The Wise Mind Group's trial: the plans, the platform owner,
 * and the clinic ready to use (WiseMindClinicSeeder), with no made-up data. Every password is temporary,
 * printed once: each person chooses their own at first sign-in.
 *
 *   php artisan migrate --force && php artisan db:seed --class=TrialServerSeeder --force
 */
class TrialServerSeeder extends Seeder
{
    /** Who runs the platform: its owner signs in to the platform console with this. */
    private const OWNER_EMAIL = 'tareqelbawab94@gmail.com';

    public function run(): void
    {
        $email = self::OWNER_EMAIL;
        $password = Str::password(16, symbols: false);
        $owner = User::create(['name' => 'Platform Owner', 'email' => $email, 'password' => $password, 'email_verified_at' => now(), 'is_password_temporary' => true]);
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);
        $this->command?->info("Platform console: {$email} / {$password} (temporary: choose your own at first sign-in)");

        $this->call(WiseMindClinicSeeder::class);
    }
}
