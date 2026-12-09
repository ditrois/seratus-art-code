<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Synthetic demonstration only. Never provisions staff or production accounts. */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo users are restricted to local/testing environments.');
        }
        foreach (['superadmin', 'admin', 'operator'] as $role) {
            $user = User::firstOrCreate(['email' => $role.'@example.invalid'], [
                'name' => 'Demo '.ucfirst($role),
                'password' => Hash::make(Str::random(64)),
            ]);
            if ($user->wasRecentlyCreated) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            $user->assignRole($role);
        }
    }
}
