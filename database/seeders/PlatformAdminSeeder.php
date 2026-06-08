<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'platform@bookify.test'],
            [
                'name' => 'Platform Admin',
                'password' => 'secret123',
            ]
        );
        $user->is_super_admin = true;
        $user->save();

        $this->command?->info('Platform admin listo:');
        $this->command?->info('  email:    platform@bookify.test');
        $this->command?->info('  password: secret123');
    }
}
