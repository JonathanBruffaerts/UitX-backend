<?php

namespace Database\Seeders;

use App\Models\EventCache;
use App\Models\Friendship;
use App\Models\User;
use App\Services\UitdatabankService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(UitdatabankService $uitdatabank): void
    {
        // Echte events rond Brussel bij publiq (1 request), vanaf volgende week: zo zijn de plannen
        // van de vrienden niet na een dag al voorbij. Zonder client id of internet blijft de cache leeg.
        $fromNextWeek = array_merge(UitdatabankService::BRUSSELS, ['dateFrom' => now()->addWeek()->toIso8601String()]);
        if ($uitdatabank->hasClientId() && ! $uitdatabank->search($fromNextWeek, 0, 40)) {
            $this->command?->warn('Geen events van publiq gekregen.');
        }

        $this->call(JuryEventSeeder::class);

        $me = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'friend_code' => 'UITX-TEST',
        ]);

        $friends = [];
        foreach (['Ahmed', 'Momo', 'Abdoul', 'Ibrahim', 'Fatima', 'Souhaila', 'Amira', 'Hamza'] as $index => $name) {
            $friends[$name] = User::factory()->create([
                'name' => $name,
                'email' => strtolower($name).'@example.com',
                'avatar_url' => 'https://i.pravatar.cc/150?img='.($index + 1),
            ]);
        }

        // Hamza heeft nog een open verzoek, de rest is vriend.
        foreach ($friends as $name => $friend) {
            Friendship::create([
                'requester_id' => $name === 'Hamza' ? $friend->id : $me->id,
                'addressee_id' => $name === 'Hamza' ? $me->id : $friend->id,
                'status' => $name === 'Hamza' ? 'pending' : 'accepted',
            ]);
        }

        // Yasmine kent de testgebruiker nog niet (toevoegen testen, ook met haar code UITX-YAS2).
        // De testgebruiker vroeg Nora al, zij antwoordde nog niet (annuleren testen).
        User::factory()->create([
            'name' => 'Yasmine',
            'email' => 'yasmine@example.com',
            'friend_code' => 'UITX-YAS2',
            'avatar_url' => 'https://i.pravatar.cc/150?img=20',
        ]);
        $nora = User::factory()->create([
            'name' => 'Nora',
            'email' => 'nora@example.com',
            'avatar_url' => 'https://i.pravatar.cc/150?img=21',
        ]);
        Friendship::create(['requester_id' => $me->id, 'addressee_id' => $nora->id, 'status' => 'pending']);

        // Vrienden gaan naar events, de testgebruiker bewaart er een paar. Daarvoor zijn 16 events nodig.
        $eventIds = EventCache::orderBy('start_date')->pluck('event_id');

        if ($eventIds->count() < 16) {
            $this->command?->warn('Te weinig events: vrienden gaan nergens naartoe.');

            return;
        }

        foreach (array_values($friends) as $index => $friend) {
            foreach ([$index % 6, ($index + 2) % 6 + 2, 8 + $index] as $eventIndex) {
                $friend->userEvents()->updateOrCreate(['event_id' => $eventIds[$eventIndex]], ['is_going' => true]);
            }
        }

        foreach ([0, 4, 8] as $eventIndex) {
            $me->userEvents()->create(['event_id' => $eventIds[$eventIndex], 'is_saved' => true]);
        }
        $me->userEvents()->create(['event_id' => $eventIds[2], 'is_going' => true]);
    }
}
