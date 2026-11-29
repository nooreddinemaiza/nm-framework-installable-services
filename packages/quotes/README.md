# Gestion des devis

Paquet indépendant de demandes publiques de devis, de gestion des lignes et des
coordonnées client, de suivi des statuts et d’export PDF/CSV.

## Dépendances

- `inventory-service` fournit les produits et variantes consultés et validés
  lors de la recherche et de la création des lignes de devis.
- Le framework hôte fournit les utilisateurs, les paramètres, les permissions
  et les composants PDF partagés.

Le seeder `Database/Seeders/PermissionsSeeder.php` déclare les permissions
`quotes.*` et les attribue aux rôles super-administrateur et administrateur.

Les demandes publiques sont disponibles sur `POST /api/quotes/submit` et la
recherche de produits sur `GET /api/quotes/catalog-search`. Le tableau de bord
est exposé sur `/dashboard/quotes`.

Les valeurs de configuration sont stockées sous `quotes.*` dans les paramètres
du framework hôte. Le dialogue, sa route de sauvegarde et la validation sont
fournis par ce paquet (`POST /dashboard/quotes/configuration`); le tableau de
bord hôte ne fait que l’inclure.
Les options d’export PDF et CSV sont vérifiées par les routes et leurs liens ne
sont affichés que lorsque l’export correspondant est autorisé.
La fiche de détail est accessible depuis la liste et présente les informations
du client, les lignes, les totaux et l’historique. Les utilisateurs autorisés
peuvent modifier les coordonnées, les lignes, les remises, les taxes et les
dates d’expiration; les modifications et leurs montants sont enregistrés dans
une transaction. Les lignes existantes conservent leurs instantanés de
catalogue; tout nouvel article est revérifié côté serveur.

Le contact par courriel est proposé uniquement si la messagerie du framework
est activée et configurée. L’envoi utilise l’adresse du client du devis, échoue
explicitement en cas d’erreur et ajoute un événement à l’historique.
Les permissions `quotes.update`, `quotes.manage_items`,
`quotes.manage_status` et `quotes.manage_internal_notes` contrôlent
respectivement l’édition, les lignes, le statut et les notes internes.

La configuration et le formulaire public utilisent des dialogues accessibles
et adaptés aux petits écrans. La réponse de confirmation publique reste visible
après l’envoi.

La conversion d’un devis accepté en commande n’est pas implémentée par le
service source actuel; elle doit être apportée par une intégration avec le
service des ventes.

Vérifier la structure :

```powershell
python tools\verify_service.py --path service-publisher-sources\services\quotes
```
