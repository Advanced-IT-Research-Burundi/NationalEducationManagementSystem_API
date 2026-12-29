<?php

use App\Models\Departement;
use App\Models\Employe;
use App\Models\Formation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Deux branches complètes (A et B) : province → commune → zone → colline → école, dans un même pays.
 */
beforeEach(function () {
    $stamps = ['created_at' => now(), 'updated_at' => now()];
    $this->pays = DB::table('pays')->insertGetId(['name' => 'Burundi', 'code' => 'BI', ...$stamps]);
    $this->ministere = DB::table('ministeres')->insertGetId(['name' => 'Education', 'pays_id' => $this->pays, ...$stamps]);

    foreach (['A', 'B'] as $b) {
        $geo = ['pays_id' => $this->pays];
        foreach (['province' => 'provinces', 'commune' => 'communes', 'zone' => 'zones', 'colline' => 'collines'] as $niveau => $table) {
            $geo["{$niveau}_id"] = DB::table($table)->insertGetId(['name' => "{$niveau} {$b}", ...$geo, ...$stamps]);
        }
        $geo['school_id'] = DB::table('schools')->insertGetId([
            'name' => "Ecole {$b}", 'code_ecole' => "EC-{$b}", 'type_ecole' => 'PUBLIQUE', 'niveau' => 'FONDAMENTAL',
            'statut' => 'ACTIVE', ...$geo, ...$stamps,
        ]);
        $this->{$b} = $geo;
    }

    $permissions = collect(['view_hr_dashboard', 'manage_hr'])
        ->map(fn ($name) => Permission::create(['name' => $name, 'guard_name' => 'api']));
    foreach ([Role::ADMIN_NATIONAL, Role::ADMIN_MINISTERE, Role::DIRECTEUR_PROVINCIAL, Role::AGENT_COMMUNAL, Role::SUPERVISEUR_ZONE, Role::DIRECTEUR_ECOLE, Role::ENSEIGNANT] as $name) {
        Role::create(['name' => $name, 'guard_name' => 'api'])->syncPermissions($permissions);
    }

    $compte = function (string $role, string $level, ?int $entityId, string $nom): User {
        $user = User::factory()->create([
            'nom' => $nom, 'prenom' => 'Test', 'statut' => 'actif',
            'admin_level' => $level, 'admin_entity_id' => $entityId,
            'school_id' => $level === 'ECOLE' ? $entityId : null,
        ]);
        $user->assignRole($role);

        return $user->fresh();
    };

    $this->compte = $compte;
    $this->comptes = [
        'national' => $compte(Role::ADMIN_NATIONAL, 'PAYS', $this->pays, 'national'),
        'ministere' => $compte(Role::ADMIN_MINISTERE, 'MINISTERE', $this->ministere, 'ministere'),
    ];
    foreach (['A', 'B'] as $b) {
        $this->comptes["province{$b}"] = $compte(Role::DIRECTEUR_PROVINCIAL, 'PROVINCE', $this->{$b}['province_id'], "province{$b}");
        $this->comptes["commune{$b}"] = $compte(Role::AGENT_COMMUNAL, 'COMMUNE', $this->{$b}['commune_id'], "commune{$b}");
        $this->comptes["zone{$b}"] = $compte(Role::SUPERVISEUR_ZONE, 'ZONE', $this->{$b}['zone_id'], "zone{$b}");
        $this->comptes["ecole{$b}"] = $compte(Role::DIRECTEUR_ECOLE, 'ECOLE', $this->{$b}['school_id'], "ecole{$b}");
    }

    $this->fiche = fn (string $nom): Employe => Employe::withoutGlobalScopes()->where('nom', $nom)->sole();
});

it('shows each account the employes of its level and below', function (string $compte, array $visibles) {
    $this->actingAs($this->comptes[$compte], 'sanctum');

    $noms = collect($this->getJson('/api/hr/employes?per_page=100')->assertSuccessful()->json('data'))->pluck('nom')->sort()->values()->all();

    expect($noms)->toBe(collect($visibles)->sort()->values()->all());
    $this->getJson('/api/hr/dashboard')->assertSuccessful()->assertJsonPath('data.total_employes', count($visibles));
})->with([
    'national' => ['national', ['national', 'ministere', 'provinceA', 'communeA', 'zoneA', 'ecoleA', 'provinceB', 'communeB', 'zoneB', 'ecoleB']],
    'ministere' => ['ministere', ['ministere', 'provinceA', 'communeA', 'zoneA', 'ecoleA', 'provinceB', 'communeB', 'zoneB', 'ecoleB']],
    'province' => ['provinceA', ['provinceA', 'communeA', 'zoneA', 'ecoleA']],
    'commune' => ['communeA', ['communeA', 'zoneA', 'ecoleA']],
    'zone' => ['zoneA', ['zoneA', 'ecoleA']],
    'ecole' => ['ecoleA', ['ecoleA']],
]);

it('hides employes of another branch on every endpoint', function () {
    $autre = ($this->fiche)('ecoleB');
    $this->actingAs($this->comptes['provinceA'], 'sanctum');

    $this->getJson("/api/hr/employes/{$autre->id}")->assertNotFound();
    $this->putJson("/api/hr/employes/{$autre->id}", ['nom' => 'X'])->assertNotFound();
    $this->deleteJson("/api/hr/employes/{$autre->id}")->assertNotFound();
    $this->postJson("/api/hr/employes/{$autre->id}/restore")->assertNotFound();
    $this->getJson("/api/hr/employes/{$autre->id}/history")->assertNotFound();
});

it('limits the activity history to visible employes', function () {
    $this->actingAs($this->comptes['ecoleA'], 'sanctum');

    $ids = collect($this->getJson('/api/hr/employes/history?per_page=100')->assertSuccessful()->json('data.data'))->pluck('subject_id')->unique()->values()->all();

    expect($ids)->toBe([($this->fiche)('ecoleA')->id]);
});

it('assigns a new employe to the level of its creator by default', function () {
    $this->actingAs($this->comptes['ecoleA'], 'sanctum');
    $this->postJson('/api/hr/employes', ['nom' => 'Nouveau', 'prenom' => 'Agent'])->assertCreated();

    $this->actingAs($this->comptes['communeB'], 'sanctum');
    $this->postJson('/api/hr/employes', ['nom' => 'Communal', 'prenom' => 'Agent'])->assertCreated();

    expect(($this->fiche)('Nouveau'))
        ->school_id->toBe($this->A['school_id'])
        ->province_id->toBe($this->A['province_id'])
        ->ministere_id->toBe($this->ministere)
        ->and(($this->fiche)('Communal'))
        ->commune_id->toBe($this->B['commune_id'])
        ->province_id->toBe($this->B['province_id'])
        ->school_id->toBeNull();
});

it('refuses to create or move an employe outside the level of the account', function () {
    $this->actingAs($this->comptes['provinceA'], 'sanctum');
    $this->postJson('/api/hr/employes', ['nom' => 'Hors', 'prenom' => 'Zone', 'school_id' => $this->B['school_id']])
        ->assertUnprocessable()->assertJsonValidationErrors('affectation');
    expect(Employe::withoutGlobalScopes()->where('nom', 'Hors')->exists())->toBeFalse();

    $id = $this->postJson('/api/hr/employes', ['nom' => 'Dedans', 'prenom' => 'Zone', 'school_id' => $this->A['school_id']])
        ->assertCreated()->json('data.id');
    $this->putJson("/api/hr/employes/{$id}", ['school_id' => $this->B['school_id']])->assertUnprocessable();
    expect(($this->fiche)('Dedans')->school_id)->toBe($this->A['school_id']);
});

it('follows the account when it is moved to another level', function () {
    $this->comptes['ecoleA']->update(['admin_level' => 'COMMUNE', 'admin_entity_id' => $this->B['commune_id'], 'school_id' => null]);

    expect(($this->fiche)('ecoleA'))
        ->school_id->toBeNull()
        ->zone_id->toBeNull()
        ->commune_id->toBe($this->B['commune_id'])
        ->province_id->toBe($this->B['province_id']);
});

it('does not duplicate the employe when a restricted account triggers the sync', function () {
    $this->actingAs($this->comptes['ecoleB'], 'sanctum');

    $this->comptes['provinceA']->update(['nom' => 'Renomme']);

    expect(Employe::withoutGlobalScopes()->where('user_id', $this->comptes['provinceA']->id)->count())->toBe(1)
        ->and(($this->fiche)('Renomme')->province_id)->toBe($this->A['province_id']);
});

it('shows a multi-school teacher in each of its schools', function () {
    $prof = ($this->compte)(Role::ENSEIGNANT, 'ECOLE', $this->A['school_id'], 'prof');
    $enseignant = DB::table('enseignants')->insertGetId(['user_id' => $prof->id, 'school_id' => $this->A['school_id'], 'matricule' => 'M1', 'statut' => 'ACTIF', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('enseignant_school')->insert(['enseignant_id' => $enseignant, 'school_id' => $this->B['school_id'], 'created_at' => now(), 'updated_at' => now()]);

    foreach (['ecoleA', 'ecoleB'] as $compte) {
        $this->actingAs($this->comptes[$compte], 'sanctum');
        expect(collect($this->getJson('/api/hr/employes')->json('data'))->pluck('nom'))->toContain('prof')->toHaveCount(2);
    }
});

it('moves the employes with their school', function () {
    School::withoutGlobalScopes()->findOrFail($this->A['school_id'])->update(collect($this->B)->except('school_id')->all());

    expect(($this->fiche)('ecoleA')->province_id)->toBe($this->B['province_id']);
});

it('limits formations to visible employes', function () {
    $formation = Formation::create(['employe_id' => ($this->fiche)('ecoleB')->id, 'intitule' => 'Pédagogie', 'type' => 'FORMATION']);
    $this->actingAs($this->comptes['ecoleA'], 'sanctum');

    $this->getJson('/api/hr/formations')->assertSuccessful()->assertJsonPath('total', 0);
    $this->getJson("/api/hr/formations/{$formation->id}")->assertNotFound();
    $this->postJson('/api/hr/formations', ['employe_id' => $formation->employe_id, 'intitule' => 'X', 'type' => 'FORMATION'])
        ->assertJsonValidationErrors('employe_id');

    $this->actingAs($this->comptes['provinceB'], 'sanctum');
    $this->getJson('/api/hr/formations')->assertJsonPath('total', 1);
});

it('keeps a departement used by employes the account cannot see', function () {
    $departement = Departement::create(['code' => 'DEP-X', 'nom' => 'X', 'statut' => 'ACTIF']);
    ($this->fiche)('ecoleB')->update(['departement_id' => $departement->id]);
    $this->actingAs($this->comptes['ecoleA'], 'sanctum');

    $this->deleteJson("/api/hr/departements/{$departement->id}")->assertUnprocessable();
});

it('backfills existing employes with the artisan command', function () {
    DB::table('employes')->update(array_fill_keys(['pays_id', 'ministere_id', 'province_id', 'commune_id', 'zone_id', 'colline_id', 'school_id'], null));
    $manuel = Employe::create(['matricule' => 'EMP-M', 'nom' => 'manuel', 'prenom' => 'M', 'zone_id' => $this->A['zone_id'], 'province_id' => $this->A['province_id']]);

    $this->artisan('hr:sync-employes')->assertSuccessful();

    expect(($this->fiche)('ecoleA')->school_id)->toBe($this->A['school_id'])
        ->and(($this->fiche)('zoneB')->province_id)->toBe($this->B['province_id'])
        ->and($manuel->fresh())->ministere_id->toBe($this->ministere)->commune_id->toBe($this->A['commune_id']);
});

it('imports employes only inside the level of the account', function () {
    $this->actingAs($this->comptes['provinceA'], 'sanctum');
    $csv = "matricule,nom,prenom,ecole\nIMP-1,Dedans,Un,EC-A\nIMP-2,Dehors,Deux,EC-B\nIMP-3,Defaut,Trois,\n";

    $this->post('/api/hr/employes/import', ['file' => UploadedFile::fake()->createWithContent('employes.csv', $csv)], ['Accept' => 'application/json'])
        ->assertSuccessful()
        ->assertJsonPath('data.created', 2)
        ->assertJsonCount(1, 'data.errors');

    expect(($this->fiche)('Dedans')->school_id)->toBe($this->A['school_id'])
        ->and(($this->fiche)('Defaut')->province_id)->toBe($this->A['province_id'])
        ->and(Employe::withoutGlobalScopes()->where('nom', 'Dehors')->exists())->toBeFalse();
});

it('lets a view-only account read but not modify the employes', function () {
    Role::findByName(Role::DIRECTEUR_ECOLE, 'api')->syncPermissions(['view_hr_dashboard']);
    $this->actingAs($this->comptes['ecoleA']->fresh(), 'sanctum');
    $id = ($this->fiche)('ecoleA')->id;

    $this->getJson("/api/hr/employes/{$id}")->assertSuccessful();
    $this->putJson("/api/hr/employes/{$id}", ['nom' => 'X'])->assertForbidden();
    $this->deleteJson("/api/hr/employes/{$id}")->assertForbidden();
    $this->postJson('/api/hr/employes', ['nom' => 'X', 'prenom' => 'Y'])->assertForbidden();
});
