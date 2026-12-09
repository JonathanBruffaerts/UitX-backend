<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['uitid_sub', 'email', 'password_hash', 'name', 'avatar_url', 'language', 'expo_push_token'])]
#[Hidden(['password_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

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

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
        ];
    }

    public function sentFriendships()
    {
        return $this->hasMany(Friendship::class, 'requester_id');
    }

    public function receivedFriendships()
    {
        return $this->hasMany(Friendship::class, 'addressee_id');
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

    public function getAuthPassword()
    {
        return $this->password_hash;
    }
}
