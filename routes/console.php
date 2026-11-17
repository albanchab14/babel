<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('babel:verifier-pairs')->everyFiveMinutes();
Schedule::command('babel:relever-textes-bannis')->everyFiveMinutes();
Schedule::command('babel:annoncer-annuaire')->everyFiveMinutes();
