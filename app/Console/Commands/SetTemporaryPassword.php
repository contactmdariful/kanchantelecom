<?php

namespace App\Console\Commands;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Owner recovery from the server terminal: the password is shown only on
 * that screen, and must be changed at the next login.
 */
class SetTemporaryPassword extends Command
{
    protected $signature = 'user:temp-password {email}';

    protected $description = 'Set a random temporary password for a user';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $password = Str::password(14, symbols: false);
        $user->password = Hash::make($password);
        $user->save();
        $user->tokens()->delete();
        Profile::where('user_id', $user->id)->update(['must_change_password' => true]);

        $this->info("Temporary password: {$password}");

        return self::SUCCESS;
    }
}
