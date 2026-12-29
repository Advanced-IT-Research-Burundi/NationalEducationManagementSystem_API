<?php

namespace Tests\Feature;

use App\Models\Colline;
use App\Models\Commune;
use App\Models\Ministere;
use App\Models\Pays;
use App\Models\Permission;
use App\Models\Province;
use App\Models\School;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SchoolMapTest extends TestCase
{
    use RefreshDatabase;

    private function createColline(): Colline
    {
        $pays = Pays::create([
            'name' => 'Burundi',
            'code' => 'BI',
        ]);

        $ministere = Ministere::create([
            'name' => 'Ministère de test',
            'pays_id' => $pays->id,
        ]);

        $province = Province::create([
            'name' => 'Province de test',
            'ministere_id' => $ministere->id,
            'pays_id' => $pays->id,
        ]);

        $commune = Commune::create([
            'name' => 'Commune de test',
            'province_id' => $province->id,
            'ministere_id' => $ministere->id,
            'pays_id' => $pays->id,
        ]);

        $zone = Zone::create([
            'name' => 'Zone de test',
            'commune_id' => $commune->id,
            'province_id' => $province->id,
            'ministere_id' => $ministere->id,
            'pays_id' => $pays->id,
        ]);

        return Colline::create([
            'name' => 'Colline de test',
            'zone_id' => $zone->id,
            'commune_id' => $commune->id,
            'province_id' => $province->id,
            'ministere_id' => $ministere->id,
            'pays_id' => $pays->id,
        ]);
    }

    private function createSchool(array $attributes = []): School
    {
        return School::withoutGlobalScopes()->create($attributes + [
            'name' => 'Test School',
            'type_ecole' => 'PUBLIQUE',
            'niveau' => 'FONDAMENTAL',
            'statut' => 'ACTIVE',
        ]);
    }

    public function test_it_saves_coordinates_on_update_without_storing_any_image(): void
    {
        Storage::fake('public');
        $school = $this->createSchool(['colline_id' => $this->createColline()->id]);

        Sanctum::actingAs(User::factory()->create(['is_super_admin' => true]));

        $this->post("/api/schools/{$school->id}", [
            '_method' => 'PUT',
            'latitude' => '-3.38',
            'longitude' => '29.36',
            'geo_image' => UploadedFile::fake()->image('geo.jpg'),
        ])->assertOk();

        $school->refresh();

        $this->assertEquals(-3.38, (float) $school->latitude);
        $this->assertEquals(29.36, (float) $school->longitude);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_map_returns_only_located_schools(): void
    {
        $collineId = $this->createColline()->id;
        $located = $this->createSchool(['colline_id' => $collineId, 'latitude' => -3.38, 'longitude' => 29.36]);
        $this->createSchool(['colline_id' => $collineId]);

        Sanctum::actingAs(User::factory()->create(['is_super_admin' => true]));

        $this->getJson('/api/schools/map')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $located->id)
            ->assertJsonPath('data.0.latitude', -3.38)
            ->assertJsonPath('total', 2);
    }

    public function test_map_is_limited_to_the_user_scope(): void
    {
        $collineId = $this->createColline()->id;
        $mine = $this->createSchool(['colline_id' => $collineId, 'latitude' => -3.38, 'longitude' => 29.36]);
        $this->createSchool(['colline_id' => $collineId, 'latitude' => -3.40, 'longitude' => 29.40]);

        $user = User::factory()->create([
            'admin_level' => 'ECOLE',
            'admin_entity_id' => $mine->id,
            'school_id' => $mine->id,
        ]);
        Permission::firstOrCreate(['name' => 'view_school', 'guard_name' => 'api']);
        $user->givePermissionTo('view_school');
        Sanctum::actingAs($user);

        $this->getJson('/api/schools/map')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('total', 1);
    }

    public function test_map_requires_school_permission(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/schools/map')->assertForbidden();
    }
}
