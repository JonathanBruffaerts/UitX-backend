<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['uitid_sub', 'email', 'password', 'name', 'avatar_url', 'expo_push_token'])]
// email ook verbergen: vrienden en zoekresultaten krijgen de user mee, die mogen je mail nie zien
#[Hidden(['password', 'email'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            // bewust nie in Fillable: anders kan iemand zichzelf admin maken via register of PATCH /me
            'is_admin' => 'boolean',
        ];
    }

    // Een geuploade foto staat als pad in de db (avatars/...), de link maken we pas hier met het adres da de gsm gebruikte.
    // Zo blijft de foto werken als het IP van de laptop verandert. Een gewone link (bv. van de seeder) blijft gewoon.
    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value && ! str_starts_with($value, 'http') ? url('storage/'.$value) : $value,
        );
    }

    // Elke nieuwe gebruiker krijgt meteen een vriendencode, ook wie later via UiTID binnenkomt.
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->friend_code ??= static::newFriendCode();
        });
    }

    // "UITX-" + 4 tekens, zonder 0, O, 1 en I. Opnieuw proberen als de code al bestaat.
    public static function newFriendCode(): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = 'UITX-';
            for ($i = 0; $i < 4; $i++) {
                $code .= $letters[random_int(0, strlen($letters) - 1)];
            }
        } while (static::where('friend_code', $code)->exists());

        return $code;
    }

    public function userEvents()
    {
        return $this->hasMany(UserEvent::class);
    }

    // Ids van geaccepteerde vrienden.
    public function friendIds()
    {
        return Friendship::query()
            ->where('status', 'accepted')
            ->where(fn ($query) => $query->where('requester_id', $this->id)->orWhere('addressee_id', $this->id))
            ->get()
            ->map(fn ($friendship) => $friendship->requester_id === $this->id ? $friendship->addressee_id : $friendship->requester_id)
            ->unique()
            ->values();
    }

    // De vriendschap (of het verzoek) tussen mij en de ander, in welke richting ook.
    public function friendshipWith(User $other)
    {
        return Friendship::query()
            ->where(fn ($query) => $query->where('requester_id', $this->id)->where('addressee_id', $other->id))
            ->orWhere(fn ($query) => $query->where('requester_id', $other->id)->where('addressee_id', $this->id));
    }

    // "friend" (geaccepteerd), "sent" (ik vroeg), "incoming" (de ander vroeg) of "none".
    public function relationTo(User $other): string
    {
        $friendship = $this->friendshipWith($other)->first();

        return match (true) {
            $friendship === null => 'none',
            $friendship->status === 'accepted' => 'friend',
            $friendship->requester_id === $this->id => 'sent',
            default => 'incoming',
        };
    }
}
