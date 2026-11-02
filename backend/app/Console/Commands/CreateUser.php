<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateUser extends Command
{
    protected $signature = 'bot:create-user {email} {--name=} {--role=viewer : owner or viewer}';

    protected $description = 'Create an app user. The password is prompted, never passed on the command line.';

    public function handle(): int
    {
        $role = $this->option('role');
        $password = $this->secret('Password (min 12 characters)');

        $validator = Validator::make(
            ['email' => $this->argument('email'), 'password' => $password, 'role' => $role],
            [
                'email' => ['required', 'email', 'unique:users,email'],
                'password' => ['required', 'string', 'min:12'],
                'role' => ['required', 'in:'.User::ROLE_OWNER.','.User::ROLE_VIEWER],
            ],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::create([
            'name' => $this->option('name') ?? $this->argument('email'),
            'email' => $this->argument('email'),
            'password' => $password,
            'role' => $role,
        ]);
        $this->info("Created {$role} user {$this->argument('email')}");

        return self::SUCCESS;
    }
}
