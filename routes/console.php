<?php

use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('cloudflare:check-ranges')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('model:prune', ['--model' => [User::class, VerificationCode::class]])->hourly();
Schedule::command('stats:snapshot')->dailyAt('00:10')->timezone('Asia/Baghdad');
Schedule::command('tests:prune')->hourly();
