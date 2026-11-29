<?php

namespace Database\Factories;

use App\Models\SsoConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SsoConnection>
 */
class SsoConnectionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'is_enabled' => true,
            'label' => 'Acme Keycloak',
            'issuer' => 'https://sso.acme.test/realms/acme',
            'client_id' => 'workdesk',
            'client_secret' => 'secret-'.fake()->uuid(),
        ];
    }

    /**
     * Indicate that the connection is saved but switched off.
     */
    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => ['is_enabled' => false]);
    }
}
