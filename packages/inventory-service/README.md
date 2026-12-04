# Gestion des produits et des stocks

Paquet indépendant du catalogue produits et du domaine Inventory : écrans
d’administration, catalogue public, mouvements de stock, réservations,
inventaires et réductions. Il reprend les services, contrôleurs, routes,
vues, scripts et migrations actuellement fournis par l’application.

- Identifiant de paquet : `inventory-service`
- Namespace : `NM\Services\InventoryService`
- Version : `1.0.19`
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
L’accueil du catalogue, la boutique et les fiches produit/service exposent
également l’inscription Newsletter si ce service est installé, actif et si
`catalog` est sélectionné dans sa configuration. Sans Newsletter, ces vues ne
résolvent aucune de ses classes et restent inchangées.
Les descriptions des fiches publiques produit/service sont assainies puis
rendues comme texte riche dans les deux versions de la vue; tout contenu de
secours non assaini est échappé.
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

Les pages publiques du paquet se trouvent sous `Views/views/` et sont rendues
avec le préfixe `views.`. Les routes publiques utilisent ces vues du paquet,
ce qui garde la navigation active cohérente entre l’accueil, la boutique, les
catégories, les marques et les fiches produit. Le jeton de formulaire nommé
`creation_token` est généré par requête; l’audit statique peut le signaler
comme secret potentiel dans les règles et libellés, mais aucune valeur de
jeton n’est stockée dans les sources.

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
