<?php

namespace App\Console\Commands;

use App\Enums\PlatformRole;
use App\Models\PlatformStaff;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Platform console access: the first owner of a new installation, then billing and support staff. */
#[Signature('platform:staff {email} {name} {--role=owner : owner, billing or support}')]
#[Description('Give a person access to the platform console; new accounts get an email to set a password')]
class CreatePlatformStaff extends Command
{
    public function handle(): int
    {
        $role = PlatformRole::tryFrom($this->option('role'));

        if ($role === null) {
            $this->error('The role must be owner, billing or support.');

            return self::FAILURE;
        }

        $user = User::firstOrCreate(
            ['email' => Str::lower($this->argument('email'))],
            ['name' => $this->argument('name'), 'password' => Str::password(40)],
        );

        PlatformStaff::updateOrCreate(['user_id' => $user->id], ['role' => $role, 'is_active' => true]);

        if ($user->wasRecentlyCreated) {
            Password::sendResetLink(['email' => $user->email]);
            $this->info("{$user->email} can open the platform console as {$role->label()}. An email to set a password was sent.");
        } else {
            $this->info("{$user->email} can now open the platform console as {$role->label()}.");
        }

        return self::SUCCESS;
    }
}
