<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('asetra:daily')->dailyAt('08:00')->withoutOverlapping();
