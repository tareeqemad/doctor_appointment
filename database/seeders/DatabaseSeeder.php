<?php

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Models\PlatformStaff;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local development: the demo clinics (DemoClinicSeeder) and a platform owner.
 * Rebuild any time with: php artisan migrate:fresh --seed (every password: "password").
 */
class DatabaseSeeder extends Seeder
{
    /** Model events stay on: they fill organization_id, ulids and authors. */
    public function run(): void
    {
        $owner = User::create(['name' => 'Platform Owner', 'email' => 'owner@vistora.test', 'password' => 'password', 'email_verified_at' => now()]);
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);

        $this->call(DemoClinicSeeder::class);
        $this->call(WiseMindClinicSeeder::class);   // the pilot clinic, from its website
        $this->call(WiseMindSampleSeeder::class);   // and made-up clients, here only

        $this->command->info('Platform console: owner@vistora.test');
    }
}
