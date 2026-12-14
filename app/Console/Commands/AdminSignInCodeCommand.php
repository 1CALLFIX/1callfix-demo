<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Security\AdminTwoStep;
use Illuminate\Console\Command;

/**
 * Owner 2026-12-14: the mail key stopped working, so no sign-in code arrived and nobody could open the admin panel. This
 * prints the code on the server's own screen instead. It only replaces the email: the right password is still needed on
 * the sign-in page, and only someone who can already open the server can run it. The code is never logged.
 */
class AdminSignInCodeCommand extends Command
{
    protected $signature = 'admin:sign-in-code {email : the admin\'s sign-in email}';

    protected $description = 'Show an admin sign-in code on this screen (when the email does not arrive)';

    public function handle(): int
    {
        $user = User::whereRaw('lower(email) = ?', [mb_strtolower(trim((string) $this->argument('email')))])->first();
        if (! $user || $user->status !== 'active' || ! AdminTwoStep::isAdmin($user)) {
            $this->error('No active admin has that email.');

            return self::FAILURE;
        }
        $code = AdminTwoStep::codeForServer($user);
        ActivityLogger::logModel(null, $user, 'Admin sign-in code printed on the server');

        $this->info('Sign-in code: '.$code);
        $this->line('1. On the admin sign-in page, type the email and password first.');
        $this->line('2. Then type this code. It works once, for 5 minutes. Do not tap "Send a new code".');

        return self::SUCCESS;
    }
}
