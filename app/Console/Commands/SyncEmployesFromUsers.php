<?php

namespace App\Console\Commands;

use App\Models\Employe;
use App\Models\User;
use App\Services\HR\EmployeAffectationService;
use App\Services\HR\EmployeSyncService;
use Illuminate\Console\Command;

class SyncEmployesFromUsers extends Command
{
    /**
     * @var string
     */
    protected $signature = 'hr:sync-employes';

    /**
     * @var string
     */
    protected $description = 'Crée ou met à jour la fiche Employé (poste, service, département, affectation) de chaque utilisateur selon son rôle';

    public function handle(EmployeSyncService $employeSync, EmployeAffectationService $affectation): int
    {
        $roles = array_keys(EmployeSyncService::ROLE_MAPPING);
        $synced = 0;

        User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', $roles))
            ->orderBy('id')
            ->chunkById(100, function ($users) use ($employeSync, &$synced) {
                foreach ($users as $user) {
                    if ($employeSync->syncUser($user)) {
                        $synced++;
                    }
                }
            });

        // Fiches sans compte synchronisable : compléter l'affectation à partir de la localisation saisie.
        $completed = 0;

        Employe::withTrashed()
            ->whereNull('ministere_id')
            ->whereNotNull('province_id')
            ->chunkById(100, function ($employes) use ($affectation, &$completed) {
                foreach ($employes as $employe) {
                    $employe->fill($affectation->complete($employe->only(EmployeAffectationService::COLUMNS)));

                    if ($employe->isDirty()) {
                        $employe->save();
                        $completed++;
                    }
                }
            });

        $sansAffectation = Employe::query()
            ->whereNull('pays_id')
            ->whereNull('ministere_id')
            ->pluck('matricule');

        if ($sansAffectation->isNotEmpty()) {
            $this->warn('Sans affectation (visibles au niveau national uniquement) : '.$sansAffectation->implode(', '));
        }

        $this->info("{$completed} affectation(s) complétée(s).");
        $this->info("{$synced} fiche(s) employé synchronisée(s).");

        return self::SUCCESS;
    }
}
