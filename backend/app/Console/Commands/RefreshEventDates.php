<?php

namespace App\Console\Commands;

use App\Models\EventCache;
use App\Services\UitdatabankService;
use Illuminate\Console\Command;

// start_date wordt berekend bij het opslaan. Bij een expo of een event met meer datums is die datum na een dag al voorbij,
// dus elke nacht opnieuw berekenen uit de payload (geen request naar publiq). 1 keer met de hand: php artisan events:refresh-dates
class RefreshEventDates extends Command
{
    protected $signature = 'events:refresh-dates';

    protected $description = 'Zet start_date van de events in de cache op de eerstvolgende datum';

    public function handle(UitdatabankService $uitdatabank): int
    {
        $changed = 0;

        foreach (EventCache::lazy() as $event) {
            $event->start_date = $uitdatabank->startDate($event->payload);

            if ($event->isDirty('start_date')) {
                $event->save();
                $changed++;
            }
        }

        $this->info("{$changed} datums aangepast.");

        return self::SUCCESS;
    }
}
