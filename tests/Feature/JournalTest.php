<?php

namespace Tests\Feature;

use App\Domain\Encounter\Models\FishEncounter;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class JournalTest extends TestCase
{
    private function manual(User $user, array $extra = []): TestResponse
    {
        return $this->actingAs($user, 'sanctum')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/encounters', $extra + [
                'client_uuid' => (string) Str::uuid(),
                'species_id' => $this->species('Channa micropeltes')->public_id,
                'caught_at' => '2026-11-30T12:30:00Z', // 20:30 in Kuala Lumpur
            ])->assertCreated();
    }

    public function test_catch_details_are_saved_and_shown(): void
    {
        $user = $this->angler();
        $id = $this->manual($user)->json('data.id');

        $this->actingAs($user, 'sanctum')->patchJson("/api/v1/encounters/{$id}", [
            'weight_kg' => 4.25,
            'length_cm' => 71,
            'method' => 'casting_lure',
            'gear_rod' => '  Shimano Zodias 6\'8" ML  ',
            'gear_reel' => 'Daiwa Tatula SV TW',
            'gear_lure' => 'Umpan Lab Toman Crank 7cm',
            'time_of_day' => 'evening',
            'location_name' => 'Tasik Kenyir',
            'lat' => 5.0, 'lng' => 102.7, 'accuracy_m' => 12,
            'region_code' => 'MY-11',
        ])->assertOk();

        $this->actingAs($user, 'sanctum')->getJson("/api/v1/encounters/{$id}")->assertOk()
            ->assertJsonPath('data.encounter_type', 'catch')
            ->assertJsonPath('data.weight_kg', 4.25)
            ->assertJsonPath('data.gear.rod', 'Shimano Zodias 6\'8" ML') // trimmed
            ->assertJsonPath('data.gear.reel', 'Daiwa Tatula SV TW')
            ->assertJsonPath('data.gear.lure', 'Umpan Lab Toman Crank 7cm')
            ->assertJsonPath('data.time_of_day', 'evening')
            ->assertJsonPath('data.location_name', 'Tasik Kenyir')
            ->assertJsonPath('data.location.lat', 5)
            ->assertJsonPath('data.region', 'MY-11');

        $this->assertNotNull(FishEncounter::query()->sole()->geohash5);
    }

    public function test_time_of_day_defaults_from_the_catch_time_in_the_users_timezone(): void
    {
        $user = $this->angler();
        $this->manual($user)->assertJsonPath('data.time_of_day', 'night'); // 20:30 MYT

        $this->manual($user, ['caught_at' => '2026-11-30T22:30:00Z', 'client_uuid' => (string) Str::uuid()])
            ->assertJsonPath('data.time_of_day', 'dawn'); // 06:30 MYT next day
    }

    public function test_switching_to_a_sighting_clears_catch_only_details(): void
    {
        $user = $this->angler();
        $id = $this->manual($user)->json('data.id');
        $this->actingAs($user, 'sanctum')->patchJson("/api/v1/encounters/{$id}", ['weight_kg' => 2, 'gear_lure' => 'Frog'])->assertOk();

        $this->actingAs($user, 'sanctum')->patchJson("/api/v1/encounters/{$id}", ['encounter_type' => 'observation', 'location_name' => 'Jeti Pulau Tuba'])
            ->assertOk()
            ->assertJsonPath('data.encounter_type', 'observation')
            ->assertJsonPath('data.weight_kg', null)
            ->assertJsonPath('data.gear.lure', null)
            ->assertJsonPath('data.method', 'observation')
            ->assertJsonPath('data.location_name', 'Jeti Pulau Tuba');
    }

    public function test_location_can_be_cleared(): void
    {
        $user = $this->angler();
        $id = $this->manual($user, ['lat' => 3.1, 'lng' => 101.6])->json('data.id');
        $this->actingAs($user, 'sanctum')->patchJson("/api/v1/encounters/{$id}", ['clear_location' => true])
            ->assertOk()->assertJsonPath('data.location', null);
        $this->assertNull(FishEncounter::query()->sole()->geohash5);
    }

    public function test_timeline_lists_newest_first_and_filters_by_type(): void
    {
        $user = $this->angler();
        $this->manual($user, ['caught_at' => '2026-10-01T01:00:00Z', 'client_uuid' => (string) Str::uuid(), 'location_name' => 'Old pond']);
        $this->manual($user, ['caught_at' => '2026-11-20T01:00:00Z', 'client_uuid' => (string) Str::uuid(), 'encounter_type' => 'observation']);

        $all = $this->actingAs($user, 'sanctum')->getJson('/api/v1/encounters')->assertOk();
        $this->assertCount(2, $all->json('data'));
        $this->assertSame('observation', $all->json('data.0.encounter_type'));
        $this->assertSame('Old pond', $all->json('data.1.location_name'));
        $this->assertSame('morning', $all->json('data.1.time_of_day'));

        $catches = $this->actingAs($user, 'sanctum')->getJson('/api/v1/encounters?type=catch')->assertOk();
        $this->assertCount(1, $catches->json('data'));
        $this->assertSame('catch', $catches->json('data.0.encounter_type'));
    }

    public function test_gear_suggestions_are_the_users_own_most_used_first(): void
    {
        $user = $this->angler();
        foreach (['Crank A', 'Frog B', 'Crank A'] as $lure) {
            $this->manual($user, ['client_uuid' => (string) Str::uuid(), 'gear_lure' => $lure, 'gear_rod' => 'Rod X']);
        }
        $this->manual($this->angler(), ['client_uuid' => (string) Str::uuid(), 'gear_lure' => 'Someone else lure']);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/encounters/gear')->assertOk()
            ->assertJsonPath('data.lure', ['Crank A', 'Frog B'])
            ->assertJsonPath('data.rod', ['Rod X'])
            ->assertJsonPath('data.reel', []);
    }
}
