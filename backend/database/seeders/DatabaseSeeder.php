<?php

namespace Database\Seeders;

use App\Models\EventCache;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(EventCacheSeeder::class);
        $this->call(JuryEventSeeder::class);

        $me = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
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

        // Vrienden gaan naar events, de testgebruiker bewaart er een paar.
        $eventIds = EventCache::orderBy('start_date')->pluck('event_id');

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
