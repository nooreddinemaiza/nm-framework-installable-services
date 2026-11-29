<?php

declare(strict_types=1);

namespace NM\Services\InventoryService\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Core\Database\Seeder;
use RuntimeException;

final class PermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        'catalog.product.view' => 'Consulter les produits du catalogue.',
        'catalog.product.create' => 'Créer des produits dans le catalogue.',
        'catalog.product.update' => 'Modifier les produits du catalogue.',
        'catalog.product.archive' => 'Retirer ou restaurer des produits du catalogue.',
        'catalog.product.delete' => 'Supprimer définitivement un produit jamais utilisé.',
        'catalog.category.manage' => 'Gérer les catégories du catalogue.',
        'catalog.brand.manage' => 'Gérer les marques du catalogue.',
        'catalog.attribute.manage' => 'Gérer les caractéristiques du catalogue.',
        'catalog.media.upload' => 'Ajouter ou supprimer des médias du catalogue.',
        'catalog.import' => 'Importer des produits dans le catalogue.',
        'catalog.export' => 'Exporter les produits du catalogue.',
        'inventory.catalog.view' => 'Consulter le catalogue Inventory.',
        'inventory.catalog.manage' => 'Gérer le catalogue Inventory.',
        'inventory.warehouse.view' => 'Consulter les entrepôts et emplacements.',
        'inventory.warehouse.manage' => 'Gérer les entrepôts et emplacements.',
        'inventory.stock.view' => 'Consulter les stocks et le journal des mouvements.',
        'inventory.stock.receive' => 'Enregistrer des réceptions de stock.',
        'inventory.stock.issue' => 'Enregistrer des sorties de stock.',
        'inventory.stock.transfer' => 'Transférer du stock entre emplacements.',
        'inventory.stock.adjust' => 'Ajuster les quantités de stock.',
        'inventory.stock.reserve' => 'Réserver ou libérer des quantités de stock.',
        'inventory.stock.count' => 'Créer et saisir des inventaires physiques.',
        'inventory.stock.validate' => 'Valider les opérations de stock.',
        'inventory.reports.view' => 'Consulter les rapports Inventory.',
        'inventory.discount.view' => 'Consulter et calculer les réductions commerciales Inventory.',
        'inventory.discount.manage' => 'Créer, modifier et activer les réductions commerciales Inventory.',
    ];

    private const ADMIN_PERMISSIONS = [
        'catalog.product.view',
        'catalog.product.create',
        'catalog.product.update',
        'catalog.product.archive',
        'catalog.product.delete',
        'catalog.category.manage',
        'catalog.brand.manage',
        'catalog.media.upload',
        'inventory.catalog.view',
        'inventory.catalog.manage',
        'inventory.warehouse.view',
        'inventory.warehouse.manage',
        'inventory.stock.view',
        'inventory.stock.receive',
        'inventory.stock.issue',
        'inventory.stock.transfer',
        'inventory.stock.adjust',
        'inventory.stock.reserve',
        'inventory.stock.count',
        'inventory.stock.validate',
        'inventory.reports.view',
        'inventory.discount.view',
        'inventory.discount.manage',
    ];

    public function run(): void
    {
        $permissions = $this->ensurePermissions();
        $this->grant('super-admin', array_keys(self::PERMISSIONS), $permissions);
        $this->grant('admin', self::ADMIN_PERMISSIONS, $permissions);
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
