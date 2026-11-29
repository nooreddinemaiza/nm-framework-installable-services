# Gestion des devis

Paquet indépendant de demandes publiques de devis, de consultation du tableau de
bord, de suivi des statuts et d’export PDF/CSV.

## Dépendances

- `inventory-service` fournit les produits et variantes consultés et validés
  lors de la recherche et de la création des lignes de devis.
- Le framework hôte fournit les utilisateurs, les paramètres, les permissions
  et les composants PDF partagés.

Les demandes publiques sont disponibles sur `POST /api/quotes/submit` et la
recherche de produits sur `GET /api/quotes/catalog-search`. Le tableau de bord
est exposé sur `/dashboard/quotes`.

Les valeurs de configuration sont stockées sous `quotes.*` dans les paramètres
du framework hôte. Le dialogue, sa route de sauvegarde et la validation sont
fournis par ce paquet (`POST /dashboard/quotes/configuration`); le tableau de
bord hôte ne fait que l’inclure.
Les options d’export PDF et CSV sont vérifiées par les routes et leurs liens ne
sont affichés que lorsque l’export correspondant est autorisé.

La conversion d’un devis accepté en commande n’est pas implémentée par le
service source actuel; elle doit être apportée par une intégration avec le
service des ventes.

Vérifier la structure :

```powershell
python tools\verify_service.py --path service-publisher-sources\services\quotes
```
