<?php

declare(strict_types=1);

namespace NM\Services\CashRegister\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Core\Database\Seeder;
use RuntimeException;

final class PermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        'cash.registers.view' => 'Consulter les caisses.',
        'cash.registers.create' => 'Créer une caisse.',
        'cash.registers.update' => 'Modifier une caisse.',
        'cash.registers.deactivate' => 'Activer, désactiver ou placer une caisse en maintenance.',
        'cash.sessions.open' => 'Ouvrir une session de caisse.',
        'cash.sessions.close' => 'Fermer une session de caisse.',
        'cash.sessions.transfer' => 'Transmettre une session à un autre caissier.',
        'cash.payments.accept' => 'Enregistrer un encaissement confirmé par le service Vente.',
        'cash.payments.view' => 'Consulter les encaissements et reçus.',
        'cash.movements.entry' => 'Enregistrer une entrée de fonds.',
        'cash.movements.outflow' => 'Enregistrer une sortie de fonds.',
        'cash.refunds.create' => 'Effectuer un remboursement autorisé.',
        'cash.operations.cancel' => 'Annuler une opération avec traçabilité.',
        'cash.sessions.variance.validate' => 'Valider les écarts de caisse.',
        'cash.reports.view' => 'Consulter les rapports de caisse.',
        'cash.payment_methods.manage' => 'Gérer les moyens de paiement de caisse.',
        'cashiers.manage' => 'Gérer les affectations des caissiers aux caisses.',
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
