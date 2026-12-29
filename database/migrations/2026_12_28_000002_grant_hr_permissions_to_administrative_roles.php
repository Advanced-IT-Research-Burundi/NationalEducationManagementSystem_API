<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/**
 * Ouvre le module RH à chaque niveau administratif, sans toucher aux autres permissions des rôles.
 * Sur une base vide, c'est RolesAndPermissionsSeeder qui s'en charge.
 */
return new class extends Migration
{
    private const VIEW = ['view_hr_dashboard', 'view_hr_employees'];

    private const MANAGE = [
        'manage_hr', 'manage_hr_employees', 'manage_hr_departments', 'manage_hr_positions', 'manage_hr_services',
        'manage_hr_functions', 'manage_hr_staff', 'manage_hr_learning', 'export_hr_reports',
    ];

    public function up(): void
    {
        $grants = [
            Role::SUPER_ADMIN => [...self::VIEW, ...self::MANAGE],
            Role::ADMIN_NATIONAL => [...self::VIEW, ...self::MANAGE],
            Role::ADMIN_MINISTERE => [...self::VIEW, ...self::MANAGE],
            Role::DIRECTEUR_PROVINCIAL => [...self::VIEW, ...self::MANAGE],
            Role::AGENT_COMMUNAL => self::VIEW,
            Role::SUPERVISEUR_ZONE => self::VIEW,
            Role::DIRECTEUR_ECOLE => self::VIEW,
        ];

        $roles = Role::query()->where('guard_name', 'api')->whereIn('name', array_keys($grants))->get();

        if ($roles->isEmpty()) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([...self::VIEW, ...self::MANAGE] as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'api'], ['group_name' => 'hr']);
        }

        foreach ($roles as $role) {
            $role->givePermissionTo($grants[$role->name]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Les permissions ont pu être attribuées autrement entre-temps : on ne les retire pas.
    }
};
