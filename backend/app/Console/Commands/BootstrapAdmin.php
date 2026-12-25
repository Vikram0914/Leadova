<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BootstrapAdmin extends Command
{
    protected $signature = 'leadova:bootstrap-admin {--workspace=Leadova} {--name=} {--email=}';

    protected $description = 'Create the initial workspace and admin without demo records';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->error('Users already exist. Initial bootstrap is disabled.');

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Admin name')));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Admin email'))));
        $password = (string) $this->secret('Admin password (minimum 12 characters)');
        $confirmation = (string) $this->secret('Confirm admin password');

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 || $password !== $confirmation) {
            $this->error('Name, email, or password is invalid. Nothing was created.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password): void {
            $workspace = Workspace::query()->create([
                'name' => trim((string) $this->option('workspace')),
                'timezone' => 'Asia/Kolkata',
            ]);

            User::query()->create([
                'workspace_id' => $workspace->id,
                'name' => $name,
                'email' => $email,
                'password_hash' => Hash::make($password),
                'role' => 'admin',
                'status' => 'active',
                'joined_at' => now()->toDateString(),
            ]);
        });

        $this->info('Workspace and initial admin created.');

        return self::SUCCESS;
    }
}
