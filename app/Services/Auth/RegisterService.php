<?php

namespace App\Services\Auth;

use App\Models\Gym;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

class RegisterService
{
    /**
     * ─────────────────────────────────────────
     * Register a traveler.
     *
     * Creates a user with role='traveler'.
     * Returns the User and a Sanctum access token.
     * ─────────────────────────────────────────
     *
     * @return array{user: User, token: NewAccessToken}
     * @throws \RuntimeException if phone is already registered
     */
    public function registerTraveler(string $phone, array $data): array
    {
        $this->assertPhoneNotTaken($phone, 'traveler');

        $user = DB::transaction(function () use ($phone, $data) {
            return User::create([
                'role'      => 'traveler',
                'phone'     => $phone,
                'name'      => trim($data['first_name'] . ' ' . $data['last_name']),
                'home_city' => $data['home_city'] ?? null,
            ]);
        });

        $token = $user->createToken('mobile', ['role:traveler']);

        return compact('user', 'token');
    }

    /**
     * ─────────────────────────────────────────
     * Register a gym owner.
     *
     * Creates a user with role='owner' and a linked Gym record.
     * Returns the User, Gym, and a Sanctum access token.
     *
     * Owners are identified by the email address they verified by OTP. A phone
     * number is optional — it is only a contact number for travelers.
     * ─────────────────────────────────────────
     *
     * @return array{user: User, gym: Gym, token: NewAccessToken}
     * @throws \RuntimeException if the email is already registered
     */
    public function registerOwner(string $email, array $data): array
    {
        $this->assertEmailNotTaken($email, 'owner');

        ['user' => $user, 'gym' => $gym] = DB::transaction(function () use ($email, $data) {
            $user = User::create([
                'role'  => 'owner',
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'name'  => $data['owner_name'],
            ]);

            $gym = Gym::create([
                'user_id'      => $user->id,
                'name'         => $data['gym_name'],
                'address_text' => $data['address_text'],
                'lat'          => $data['lat'],
                'lng'          => $data['lng'],
                'city'         => $data['city'] ?? null,
                'area'         => $data['area'] ?? null,
                'monthly_rate' => (int) $data['monthly_rate'],
                'upi_id'       => $data['upi_id'] ?? null,
                'status'       => 'active', 
                'mapbox_place_id' => $data['mapbox_place_id'] ?? null,
            ]);

            $monthly = $gym->monthly_rate;
            $gym->plans()->createMany([
                ['name' => '1 Day Pass',   'duration' => 1, 'unit' => 'day',   'price' => round($monthly * 0.10), 'is_default' => true],
                ['name' => '3 Day Pass',   'duration' => 3, 'unit' => 'day',   'price' => round($monthly * 0.25), 'is_default' => true],
                ['name' => '7 Day Pass',   'duration' => 7, 'unit' => 'day',   'price' => round($monthly * 0.50), 'is_default' => true],
                ['name' => '1 Month Pass', 'duration' => 1, 'unit' => 'month', 'price' => $monthly,               'is_default' => true],
            ]);

            return compact('user', 'gym');
        });

        $token = $user->createToken('mobile', ['role:owner']);

        return compact('user', 'gym', 'token');
    }

    // ─────────────────────────────────────────

    /**
     * Throws if a user with this phone+role combo already exists.
     * A phone number can technically be both a traveler and an owner
     * (two separate accounts) — so we scope the check to role.
     */
    private function assertPhoneNotTaken(string $phone, string $role): void
    {
        $exists = User::where('phone', $phone)
            ->where('role', $role)
            ->exists();

        if ($exists) {
            throw new \RuntimeException(
                "This phone number is already registered as a {$role}."
            );
        }
    }

    /**
     * Throws if a user with this email+role combo already exists.
     * Scoped to role for the same reason as the phone check above — the
     * users table has a unique index on (email, role), not on email alone.
     */
    private function assertEmailNotTaken(string $email, string $role): void
    {
        $exists = User::where('email', $email)
            ->where('role', $role)
            ->exists();

        if ($exists) {
            throw new \RuntimeException(
                "This email address is already registered as a {$role}."
            );
        }
    }
}