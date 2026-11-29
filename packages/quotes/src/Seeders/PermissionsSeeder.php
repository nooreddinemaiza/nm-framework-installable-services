<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Core\Database\Seeder;
use RuntimeException;

final class PermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        'quotes.view' => 'Consulter les devis.',
        'quotes.create' => 'Créer des devis.',
        'quotes.update' => 'Modifier les informations et les lignes des devis.',
        'quotes.delete' => 'Supprimer ou archiver les devis autorisés.',
        'quotes.manage_status' => 'Modifier les statuts des devis.',
        'quotes.export_csv' => 'Exporter les devis au format CSV.',
        'quotes.export_pdf' => 'Exporter les devis au format PDF.',
        'quotes.view_history' => 'Consulter l’historique des devis.',
        'quotes.manage_items' => 'Ajouter ou supprimer les lignes d’un devis.',
        'quotes.manage_internal_notes' => 'Gérer les notes internes des devis.',
        'quotes.catalog.manage' => 'Gérer le catalogue public des devis.',
        'quotes.manage_responses' => 'Créer et envoyer les versions chiffrées des devis.',
    ];

    public function run(): void
    {
        $permissions = $this->ensurePermissions();
        $this->grant('super-admin', array_keys(self::PERMISSIONS), $permissions);
        $this->grant('admin', array_keys(self::PERMISSIONS), $permissions);
    }

    /**
     * @return array<string, Permission>
     */
    private function ensurePermissions(): array
    {
        $permissions = [];
        foreach (self::PERMISSIONS as $name => $description) {
            $permission = Permission::findByName($name);
            if ($permission === null) {
                Permission::create(['name' => $name, 'description' => $description]);
                $permission = Permission::findByName($name);
            }
            if (!$permission instanceof Permission) {
                throw new RuntimeException("Impossible de créer la permission [{$name}].");
            }
            $permissions[$name] = $permission;
        }

        return $permissions;
    }

    /**
     * @param list<string> $names
     * @param array<string, Permission> $permissions
     */
    private function grant(string $roleSlug, array $names, array $permissions): void
    {
        $role = Role::findBySlug($roleSlug);
        if ($role === null) {
            return;
        }
        foreach ($names as $name) {
            $permission = $permissions[$name] ?? null;
            if (!$permission instanceof Permission) {
                throw new RuntimeException("La permission [{$name}] n’a pas été chargée.");
            }
            $role->grantPermission($permission);
        }
    }
}
