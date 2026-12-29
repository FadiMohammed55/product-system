<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdmin extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'app:create-admin';

    /**
     * The console command description.
     */
    protected $description = 'Create an administrator account securely';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = trim($this->ask('Admin Name') ?? '');
        $email = strtolower(trim($this->ask('Admin Email') ?? ''));

        if (
            $name === '' ||
            mb_strlen($name, 'UTF-8') > 255 ||
            strlen($email) > 255 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $this->error('Please enter a valid name and email address.');

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error('This email address is already in use.');

            return self::FAILURE;
        }

        $password = $this->secret('Admin Password');

        if (
            empty($password) ||
            strlen($password) < 12 ||
            strlen($password) > 72
        ) {
            $this->error('The password must be between 12 and 72 bytes long.');

            return self::FAILURE;
        }

        $confirmation = $this->secret('Confirm Admin Password');

        if ($password !== $confirmation) {
            $this->error('The passwords do not match.');

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'admin',
        ]);

        $this->info('Administrator account created successfully.');

        return self::SUCCESS;
    }
}