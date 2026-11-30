<?php

namespace Database\Seeders;

use App\Actions\Settings\InstallDefaultConstants;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $clinic = Organization::factory()->create(['name' => 'Demo Family Clinic']);
        (new InstallDefaultConstants)->handle($clinic);

        // Synthetic patients for local development (no real PHI)
        Patient::factory(60)->for($clinic)->create();
    }
}
