<?php

namespace App\Support;

use App\Models\Niveau;
use Illuminate\Support\Str;

class AcademicCycleHelper
{
    public const CATEGORIES = ['PRESCOLAIRE', 'FONDAMENTAL', 'POST_FONDAMENTAL', 'SECONDAIRE', 'SUPERIEUR'];

    /**
     * Teaching level of a niveau from its cycle name, falling back to its type name
     * (types may mix levels, e.g. "Post_Fondamental GP + 4ème cycle du Fondamental").
     */
    public static function categorie(?string $cycleNom, ?string $typeNom): ?string
    {
        foreach ([$cycleNom, $typeNom] as $nom) {
            $nom = Str::lower(Str::ascii((string) $nom));

            $categorie = match (true) {
                Str::contains($nom, ['matern', 'prescolaire']) => 'PRESCOLAIRE',
                $nom === 'cycle 5', Str::contains($nom, ['post_fond', 'post-fond', 'post fond']) => 'POST_FONDAMENTAL',
                in_array($nom, ['cycle 1', 'cycle 2', 'cycle 3', 'cycle 4'], true), Str::contains($nom, 'fondamental') => 'FONDAMENTAL',
                Str::contains($nom, 'secondaire') => 'SECONDAIRE',
                Str::contains($nom, 'superieur') => 'SUPERIEUR',
                default => null,
            };

            if ($categorie !== null) {
                return $categorie;
            }
        }

        return null;
    }

    /**
     * Post-fondamental: Cycle 5 (seeds), legacy POST_FONDAMENTAL, or type scolaire Post-Fondamental.
     */
    public static function isPostFondamental(?Niveau $niveau): bool
    {
        if (!$niveau) {
            return false;
        }

        $cycleNom = optional($niveau->relationLoaded('cycleScolaire')
            ? $niveau->getRelation('cycleScolaire')
            : $niveau->cycleScolaire)->nom;

        if (in_array($cycleNom, ['Cycle 5', 'Post_Fondamental'], true)) {
            return true;
        }

        $typeNom = optional($niveau->relationLoaded('typeScolaire')
            ? $niveau->getRelation('typeScolaire')
            : $niveau->typeScolaire)->nom;

        return $typeNom === 'Post-Fondamental';
    }

    public static function usesPostFondamentalBulletinLayout(?Niveau $niveau): bool
    {
        if (!$niveau) {
            return false;
        }

        $cycleNom = optional($niveau->relationLoaded('cycleScolaire')
            ? $niveau->getRelation('cycleScolaire')
            : $niveau->cycleScolaire)->nom;


        return in_array($cycleNom, ['Cycle 5', 'Post_Fondamental', 'Secondaire'], true);
    }
}
