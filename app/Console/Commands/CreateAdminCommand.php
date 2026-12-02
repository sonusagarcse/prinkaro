<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdminCommand extends Command
{
    protected $signature = 'printkaro:create-admin
                            {--name=PrintKaro Admin : Admin full name}
                            {--email= : Admin email address}
                            {--password= : Admin password}';

    protected $description = 'Create or update a PrintKaro Super Admin user';

    public function handle(): int
    {
        $email = $this->option('email') ?: $this->ask('Admin email address');
        $name = $this->option('name');
        $password = $this->option('password') ?: $this->secret('Admin password (min 8 chars)');

        if (strlen((string) $password) < 8) {
            $this->error('Password must be at least 8 characters.');
            return self::FAILURE;
        }

        $role = Role::where('slug', Role::SUPER_ADMIN)->first();
        if (!$role) {
            $this->error('Roles are not seeded yet. Run php artisan db:seed --class=RoleAndPermissionSeeder first.');
            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make($password),
                'role_id' => $role->id,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $this->info("Super Admin ready: {$user->email} (ID: {$user->id})");
        return self::SUCCESS;
    }
}
