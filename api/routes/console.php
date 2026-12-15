<?php

use Illuminate\Support\Facades\Schedule;

foreach (config('obralia.rates.schedule') as $time) {
    Schedule::command('obralia:fetch-rates')->dailyAt($time)->timezone(config('app.timezone'))->withoutOverlapping();
}
Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('request_logs')->where('created_at', '<', now()->subDays(90))->delete())->daily();
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('user_otps')->where('created_at', '<', now()->subDays(7))->delete())->daily();
