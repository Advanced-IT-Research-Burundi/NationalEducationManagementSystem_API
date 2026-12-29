<?php

namespace App\Services\HR;

use App\Models\Employe;
use App\Models\Enseignant;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Scopes\AdminScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Détermine l'affectation administrative d'un employé (pays → école).
 * C'est sur ces colonnes que AdminScope filtre les employés visibles par chaque compte.
 */
class EmployeAffectationService
{
    /**
     * @var list<string>
     */
    public const COLUMNS = ['pays_id', 'ministere_id', 'province_id', 'commune_id', 'zone_id', 'colline_id', 'school_id'];

    /**
     * Du niveau le plus précis au plus large : colonne => table.
     *
     * @var array<string, string>
     */
    private const LEVELS = [
        'school_id' => 'schools',
        'colline_id' => 'collines',
        'zone_id' => 'zones',
        'commune_id' => 'communes',
        'province_id' => 'provinces',
        'ministere_id' => 'ministeres',
        'pays_id' => 'pays',
    ];

    /**
     * Enregistre un employé saisi par un utilisateur, et refuse une affectation hors de son périmètre.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Employe $employe, array $data, ?User $actor): Employe
    {
        return DB::transaction(function () use ($employe, $data, $actor): Employe {
            $employe->fill($data);
            $employe->fill($this->resolve($employe, $actor))->save();

            if (! Employe::withTrashed()->whereKey($employe->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'affectation' => 'Cette affectation est en dehors de votre niveau administratif.',
                ]);
            }

            return $employe;
        });
    }

    /**
     * Affectation d'après le compte utilisateur, ou null si le compte n'est rattaché à aucune entité.
     *
     * @return array<string, int|null>|null
     */
    public function forUser(User $user): ?array
    {
        $entityId = $user->admin_entity_id;

        $affectation = match ($user->admin_level) {
            'PAYS' => ['pays_id' => $entityId ?? $user->pays_id],
            'MINISTERE' => ['ministere_id' => $entityId ?? $user->ministere_id],
            'PROVINCE' => ['province_id' => $entityId ?? $user->province_id],
            'COMMUNE' => ['commune_id' => $entityId ?? $user->commune_id],
            'ZONE' => ['zone_id' => $entityId ?? $user->zone_id],
            'COLLINE' => ['colline_id' => $entityId ?? $user->colline_id],
            default => ['school_id' => $this->schoolIdFor($user)],
        };

        return array_filter($affectation) === [] ? null : $this->complete($affectation);
    }

    /**
     * Complète une affectation : l'entité la plus précise détermine tous les niveaux supérieurs.
     *
     * @param  array<string, mixed>  $affectation
     * @return array<string, int|null>
     */
    public function complete(array $affectation): array
    {
        $resolved = array_fill_keys(self::COLUMNS, null);

        foreach (self::LEVELS as $column => $table) {
            $id = $resolved[$column] ?? ($this->hasPreciseLevel($resolved) ? null : ($affectation[$column] ?? null));

            if (! $id) {
                continue;
            }

            $entity = DB::table($table)->where('id', $id)->first();

            if (! $entity) {
                continue;
            }

            $resolved[$column] = (int) $id;

            foreach (self::COLUMNS as $parent) {
                $resolved[$parent] ??= isset($entity->{$parent}) ? (int) $entity->{$parent} : null;
            }
        }

        if ($resolved['province_id'] && ! $resolved['ministere_id'] && $resolved['pays_id']) {
            $resolved['ministere_id'] = $this->onlyMinistereOf($resolved['pays_id']);
        }

        return $resolved;
    }

    /**
     * @return array<string, int|null>
     */
    private function resolve(Employe $employe, ?User $actor): array
    {
        $linkedUser = $employe->user_id ? User::find($employe->user_id) : null;

        // Un employé lié à un compte suit toujours l'affectation de ce compte.
        if ($linkedUser && $affectation = $this->forUser($linkedUser)) {
            return $affectation;
        }

        $actorAffectation = $actor ? $this->forUser($actor) : null;
        $affectation = Arr::only($employe->getAttributes(), self::COLUMNS);

        if (array_filter($affectation) === [] || (! empty($actorAffectation['school_id']) && ! $employe->exists)) {
            $affectation = $actorAffectation ?? [];
        }

        return $this->complete($affectation);
    }

    private function schoolIdFor(User $user): ?int
    {
        $schoolId = $user->hasRole(Role::ENSEIGNANT)
            ? Enseignant::withoutGlobalScope(AdminScope::class)->where('user_id', $user->id)->value('school_id')
            : null;

        if (! $schoolId && $user->admin_level === 'ECOLE') {
            $schoolId = $user->admin_entity_id;
        }

        $schoolId = $schoolId
            ?: $user->school_id
            ?: School::withoutGlobalScopes()->where('directeur_id', $user->id)->whereNull('deleted_at')->value('id');

        return $schoolId ? (int) $schoolId : null;
    }

    /**
     * @param  array<string, int|null>  $resolved
     */
    private function hasPreciseLevel(array $resolved): bool
    {
        return array_filter($resolved) !== [];
    }

    /**
     * Les provinces et écoles n'indiquent pas toujours leur ministère : il n'est déduit que s'il est unique dans le pays.
     */
    private function onlyMinistereOf(int $paysId): ?int
    {
        $ids = DB::table('ministeres')->where('pays_id', $paysId)->whereNull('deleted_at')->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
}
