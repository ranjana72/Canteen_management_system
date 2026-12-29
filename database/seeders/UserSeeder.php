<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $adminPassword = $this->resolvePassword('app.seed.admin_password', 'admin');
        $kitchenPassword = $this->resolvePassword('app.seed.kitchen_password', 'kitchen');

        // Admin User
        $admin = User::firstOrNew(['email' => config('app.seed.admin_email')]);
        $admin->name = 'Administrator';
        $admin->password = $adminPassword;
        $admin->role = 'admin';
        $admin->save();

        // Kitchen User
        $kitchen = User::firstOrNew(['email' => config('app.seed.kitchen_email')]);
        $kitchen->name = 'Kitchen Staff';
        $kitchen->password = $kitchenPassword;
        $kitchen->role = 'kitchen';
        $kitchen->save();
    }

    private function resolvePassword(string $configKey, string $label): string
    {
        $password = config($configKey);

        if (is_string($password) && $password !== '') {
            if (strlen($password) < 8) {
                throw new RuntimeException("{$configKey} must be at least 8 characters long.");
            }

            return $password;
        }

        if (app()->environment('production')) {
            throw new RuntimeException("{$configKey} must be set in production before seeding {$label} user.");
        }

        $generated = Str::password(16);
        $this->command?->warn("Generated temporary {$label} password ({$configKey} not set): {$generated}");

        return $generated;
    }
}
