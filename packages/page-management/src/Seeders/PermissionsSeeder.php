<?php

declare(strict_types=1);

namespace NM\Services\PageManagement\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Core\Database\Seeder;
use RuntimeException;

final class PermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        'pages.view' => 'Consulter les pages et leurs prévisualisations autorisées.',
        'pages.create' => 'Créer des pages.',
        'pages.update' => 'Modifier des pages et leur structure.',
        'pages.delete' => 'Supprimer des pages non référencées.',
        'pages.publish' => 'Publier et dépublier des pages.',
        'pages.archive' => 'Archiver des pages.',
        'pages.preview' => 'Prévisualiser les pages non publiées.',
        'pages.manage_templates' => 'Gérer les templates personnalisés de pages.',
        'pages.manage_sections' => 'Gérer la bibliothèque et les sections de pages.',
        'pages.manage_blocks' => 'Gérer le contenu des blocs de pages.',
        'pages.manage_navigation' => 'Gérer les menus et leur navigation.',
        'pages.manage_seo' => 'Gérer les métadonnées SEO des pages.',
        'pages.manage_settings' => 'Gérer les layouts et paramètres d’affichage des pages.',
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
