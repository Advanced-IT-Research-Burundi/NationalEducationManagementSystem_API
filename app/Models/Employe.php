<?php

namespace App\Models;

use App\Scopes\AdminScope;
use App\Traits\HasDataScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Employe extends Model
{
    use HasDataScope, HasFactory, LogsActivity, SoftDeletes;

    public const STATUT_ACTIF = 'ACTIF';

    public const STATUT_SUSPENDU = 'SUSPENDU';

    public const STATUT_CONGE = 'CONGE';

    public const STATUT_DEMISSIONNAIRE = 'DEMISSIONNAIRE';

    public const STATUT_RETRAITE = 'RETRAITE';

    public const STATUT_DECEDE = 'DECEDE';

    protected $fillable = [
        'user_id',
        'departement_id',
        'poste_id',
        'service_id',
        'superieur_id',
        'matricule',
        'photo_path',
        'nom',
        'prenom',
        'sexe',
        'date_naissance',
        'lieu_naissance',
        'nationalite',
        'etat_civil',
        'telephone',
        'email',
        'adresse',
        'ville',
        'province',
        'pays',
        'pays_id',
        'ministere_id',
        'province_id',
        'commune_id',
        'zone_id',
        'colline_id',
        'school_id',
        'date_embauche',
        'type_contrat',
        'date_debut_contrat',
        'date_fin_contrat',
        'salaire_base',
        'mode_paiement',
        'numero_cnss',
        'numero_nif',
        'lieu_travail',
        'temps_travail',
        'statut',
        'is_archived',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'date_naissance' => 'date',
        'date_embauche' => 'date',
        'date_debut_contrat' => 'date',
        'date_fin_contrat' => 'date',
        'salaire_base' => 'decimal:2',
        'is_archived' => 'boolean',
    ];

    protected $appends = ['nom_complet', 'photo_url'];

    public function getNomCompletAttribute(): string
    {
        return trim(($this->nom ?? '').' '.($this->prenom ?? ''));
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        if (filter_var($this->photo_path, FILTER_VALIDATE_URL)) {
            return $this->photo_path;
        }

        if (str_starts_with($this->photo_path, '/')) {
            return $this->photo_path;
        }

        $relativePath = ltrim($this->photo_path, '/');

        if (! Storage::disk('public')->exists($relativePath)) {
            return null;
        }

        return asset('storage/'.$relativePath);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function departement(): BelongsTo
    {
        return $this->belongsTo(Departement::class);
    }

    public function poste(): BelongsTo
    {
        return $this->belongsTo(Poste::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function pays(): BelongsTo
    {
        return $this->belongsTo(Pays::class);
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function commune(): BelongsTo
    {
        return $this->belongsTo(Commune::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function colline(): BelongsTo
    {
        return $this->belongsTo(Colline::class);
    }

    public function ministere(): BelongsTo
    {
        return $this->belongsTo(Ministere::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class)->withoutGlobalScope(AdminScope::class);
    }

    /**
     * Le supérieur peut relever d'un niveau que le compte connecté ne voit pas.
     */
    public function superieur(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superieur_id')->withoutGlobalScope(AdminScope::class);
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function modificateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeDocument::class);
    }

    public function formations(): HasMany
    {
        return $this->hasMany(Formation::class);
    }
}
