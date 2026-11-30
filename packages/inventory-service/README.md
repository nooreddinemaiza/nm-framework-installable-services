# Gestion des produits et des stocks

Paquet indépendant du catalogue produits et du domaine Inventory : écrans
d’administration, catalogue public, mouvements de stock, réservations,
inventaires et réductions. Il reprend les services, contrôleurs, routes,
vues, scripts et migrations actuellement fournis par l’application.

- Identifiant de paquet : `inventory-service`
- Namespace : `NM\Services\InventoryService`
- Version : `1.0.11`
- PHP minimal : `8.3`

Le paquet fournit ses bindings, sa configuration par défaut et ses migrations.
Son seeder `Database/Seeders/PermissionsSeeder.php` déclare les permissions
`catalog.*` et `inventory.*` utilisées par ses contrôleurs et ses vues, puis
les attribue aux rôles super-administrateur et administrateur.
Il fournit également le dialogue de configuration Inventory dans les paramètres
des services installés (`/dashboard/inventory/configuration`) et dans sa page
d’administration.
Les pages publiques des produits, catégories et marques n’affichent le widget
de demande de devis que lorsque le paquet optionnel `quotes` est actif. Ce
dernier dépend d’`inventory-service` pour rechercher et valider les produits.
Le code actuellement présent dans l’application n’est pas supprimé ni déplacé
dans cette étape : le paquet est une copie indépendante à vérifier avant toute
publication et tout basculement du runtime.
Le package enregistre son fournisseur auprès du registre sitemap du framework.
Les produits, catégories et marques actifs sont donc inclus dans `/sitemap.xml`;
les changements de slug, désactivations et suppressions sont reflétés à la
requête suivante. Les routes de liste publiques restent également déclarées.
Lorsque la boutique Sales est configurée et active, les fiches produit
affichent l’ajout au panier et la navigation publique propose le suivi de
commande. Les scripts du client API tolèrent aussi les chargements répétés
sans redéfinir leurs propriétés globales non configurables.

Vérifier la structure :

```powershell
python tools\verify_service.py --path service-publisher-sources\services\inventory-service
```

Préparer l’archive signée sans publication GitHub :

```powershell
python tools\publish_service.py `
  --source service-publisher-sources\services\inventory-service `
  --owner mon-organisation `
  --repository registre-services `
  --key-id hello-release-2026
```
