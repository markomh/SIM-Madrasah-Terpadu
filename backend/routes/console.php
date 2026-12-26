<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Retensi data pengajuan mutasi masuk yang ditolak (SRS Bab 10 poin 31).
Schedule::command('mutasi:hapus-data-ditolak')->daily();
