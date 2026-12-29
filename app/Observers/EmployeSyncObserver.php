<?php

namespace App\Observers;

use App\Models\Employe;
use App\Models\Enseignant;
use App\Models\School;
use App\Models\User;
use App\Scopes\AdminScope;
use App\Services\HR\EmployeAffectationService;
use App\Services\HR\EmployeSyncService;

/**
 * Répercute sur la fiche Employé les changements d'identité ou d'affectation d'un utilisateur, d'un enseignant ou d'une école.
 */
class EmployeSyncObserver
{
    public function __construct(
        public EmployeSyncService $employeSync,
        public EmployeAffectationService $affectation,
    ) {}

    public function saved(User|Enseignant|School $model): void
    {
        if ($model instanceof User) {
            if ($model->wasChanged([
                'name', 'nom', 'prenom', 'email',
                'admin_level', 'admin_entity_id', ...EmployeAffectationService::COLUMNS,
            ])) {
                $this->employeSync->syncUser($model);
            }

            return;
        }

        if ($model instanceof School) {
            if ($model->wasChanged(EmployeAffectationService::COLUMNS)) {
                Employe::withTrashed()
                    ->withoutGlobalScope(AdminScope::class)
                    ->where('school_id', $model->id)
                    ->update($this->affectation->complete(['school_id' => $model->id]));
            }

            return;
        }

        if ($model->user) {
            $this->employeSync->syncUser($model->user);
        }
    }
}
