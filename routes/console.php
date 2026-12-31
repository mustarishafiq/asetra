<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('asetra:daily')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('asetra:pay')->everyFiveMinutes()->withoutOverlapping(10);
