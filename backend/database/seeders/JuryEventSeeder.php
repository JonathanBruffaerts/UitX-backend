<?php

namespace Database\Seeders;

use App\Models\EventCache;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JuryEventSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('jury_events')->delete();

        foreach (EventCache::orderBy('start_date')->skip(3)->take(5)->pluck('event_id') as $eventId) {
            DB::table('jury_events')->insert(['event_id' => $eventId]);
        }
    }
}
