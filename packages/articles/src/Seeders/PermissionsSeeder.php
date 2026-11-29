<?php

declare(strict_types=1);

namespace NM\Services\Articles\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Core\Database\Seeder;
use RuntimeException;

final class PermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        'articles.view' => 'Consulter la liste et les détails des articles.',
        'articles.create' => 'Créer un article.',
        'articles.update' => 'Modifier un article existant.',
        'articles.publish' => 'Publier et dépublier un article.',
        'articles.delete' => 'Supprimer ou archiver un article.',
        'articles.categories.manage' => 'Gérer les catégories d’articles.',
        'articles.stats.view' => 'Consulter les statistiques et classements des articles.',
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
