# Gestion des ventes

Paquet indépendant du service Sales : applications clientes, clés d’accès,
connecteurs, paniers, commandes, journal de paiements, boutique en ligne,
tableau de bord, statistiques, exports et confirmation de commande.

- Identifiant : `sales-service`
- Namespace : `NM\Services\SalesService`
- Version : `1.0.2`
- PHP minimal : `8.3`
- Dépendance obligatoire : `inventory-service` (catalogue, prix, stock et finalisation)

Le paquet reprend le domaine, les modèles, les migrations, le fournisseur de
services, les contrôleurs, les routes, les vues et les scripts utilisés par
l’application. Il attend aussi le socle hôte partagé pour l’authentification,
les utilisateurs, les permissions, la navigation et le courrier (`App\Models\User`,
`App\Helpers\NavbarFactory`, `App\Services\Mail`).
La boutique publique fournit le panier, le checkout et le suivi client sur
`/suivi-commande`; la navigation du catalogue affiche ce lien lorsque la
boutique est configurée et que le service Sales est actif.
Le seeder `Database/Seeders/PermissionsSeeder.php` déclare les permissions
`sales.orders.*` et les attribue aux rôles super-administrateur et administrateur.

Le service dépend d’`inventory-service` pour le catalogue, les prix, les
réductions et le stock. Ses migrations sont incluses dans l’archive du paquet
et sont appliquées par le gestionnaire de services indépendants.

Vérifier la structure :

```powershell
python tools\verify_service.py --path service-publisher-sources\services\sales-service
```

Préparer l’archive signée sans publication GitHub :

```powershell
python tools\publish_service.py `
  --source service-publisher-sources\services\sales-service `
  --owner mon-organisation `
  --repository registre-services `
  --key-id sales-service-release
```
