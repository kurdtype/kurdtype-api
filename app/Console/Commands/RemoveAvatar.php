<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AvatarService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('avatar:remove {username : The username, in any spelling the site accepts}')]
#[Description('Remove a bad profile picture')]
class RemoveAvatar extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AvatarService $avatars): int
    {
        $user = User::query()->where('username', User::normalizeUsername($this->argument('username')))->first();

        if ($user === null) {
            $this->error('No such user.');

            return self::FAILURE;
        }

        $avatars->remove($user);
        $this->info("Removed the picture of {$user->username}.");

        return self::SUCCESS;
    }
}
