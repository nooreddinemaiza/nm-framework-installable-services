<?php

declare(strict_types=1);

namespace NM\Services\Messaging\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Core\Database\Seeder;
use RuntimeException;

final class PermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        'conversations.management' => 'Accéder à la gestion des conversations.',
        'conversations.start' => 'Commencer une conversation.',
        'conversations.participate' => 'Joindre les conversations.',
        'conversations.suspend' => 'Terminer les conversations.',
        'conversations.delete' => 'Supprimer les conversations.',
        'conversations.preserve' => 'Préserver les conversations.',
    ];

    private const ADMIN_PERMISSIONS = [
        'conversations.management',
        'conversations.start',
        'conversations.participate',
        'conversations.suspend',
        'conversations.delete',
        'conversations.preserve',
    ];

    private const MODERATOR_PERMISSIONS = [
        'conversations.management',
        'conversations.start',
        'conversations.participate',
        'conversations.suspend',
    ];

    public function run(): void
    {
        $permissions = $this->ensurePermissions();
        $this->grant('super-admin', array_keys(self::PERMISSIONS), $permissions);
        $this->grant('admin', self::ADMIN_PERMISSIONS, $permissions);
        $this->grant('moderator', self::MODERATOR_PERMISSIONS, $permissions);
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
