<?php

use App\Enums\AppMode;
use App\Services\RetentionService;
use App\Support\Toll;
use Illuminate\Support\Facades\Schedule;

Schedule::command('toll:sync')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->when(fn (): bool => AppMode::isBooth() && Toll::syncEnabled());

Schedule::command('toll:prune')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->when(fn (): bool => app(RetentionService::class)->isEnabled());
