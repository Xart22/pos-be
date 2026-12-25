<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class IssuePosToken extends Command
{
    protected $signature = 'pos:token {userId=1} {--name=pos-device}';

    protected $description = 'Issue a Sanctum device token for the POS app (no login UI)';

    public function handle(): int
    {
        $user = User::find($this->argument('userId'));
        if (!$user) {
            $this->error('User not found.');
            return self::FAILURE;
        }

        $token = $user->createToken($this->option('name'))->plainTextToken;

        $this->info("POS API token for user #{$user->id} ({$user->name}):");
        $this->line($token);
        $this->newLine();
        $this->comment('Build Flutter with:');
        $this->line("flutter build apk --dart-define=POS_API_TOKEN={$token}");

        return self::SUCCESS;
    }
}
