# Gestion des devis

Service indépendant `quotes` — version `1.1.8`. Il fournit un catalogue de
produits, services et forfaits, un parcours public de demande, ainsi que des
outils administratifs de suivi et de réponse commerciale versionnée.

## Fonctionnalités

- Catalogue public avec catégories, recherche, détail des offres et options.
- Ajout des offres au panier depuis un dialogue, sans navigation ni
  rechargement; les opérations sont envoyées par le client API du framework.
- Panier conservé en session; prix, libellés et options sont recalculés côté
  serveur à partir du catalogue du service.
- Formulaire HTML de repli sur la fiche d’offre lorsque JavaScript est désactivé.
- Formulaire de demande avec coordonnées, date souhaitée, budget indicatif et
  pièces jointes PDF/JPG/PNG (cinq fichiers maximum, 10 Mo chacun).
- Gestion des coordonnées et des lignes de chaque demande, historique des
  changements et téléchargement authentifié des pièces jointes.
- Propositions commerciales en versions successives, avec remises, taxes,
  conditions, date de validité, PDF et envoi par courriel.
- Exports CSV/PDF des demandes et notifications client/équipe lorsque la
  messagerie du framework est configurée.

## Dépendances et données

Le paquet ne dépend d’aucun autre service. Les utilisateurs, rôles, paramètres,
la base de données, la messagerie et le moteur PDF sont fournis par le
framework hôte. L’extension PHP `fileinfo` est requise pour valider les
pièces jointes.

Lors de la migration, si les tables Inventory existent, leurs catégories,
produits et variantes sont importés une fois dans le catalogue Devis. Cette
importation initiale ne crée pas de dépendance à Inventory à l’exécution. Le
catalogue Devis devient autonome et doit ensuite être géré dans ce service.
Les demandes historiques sont conservées; les anciens statuts sont normalisés
et leurs anciennes lignes sont reliées au catalogue importé lorsque possible.

## Installation

```text
php bin/console service:install quotes
php bin/console service:migrate quotes
php bin/console service:enable quotes
```

Le seeder `Database/Seeders/PermissionsSeeder.php` crée et attribue, de façon
idempotente, les permissions propres au service aux rôles `super-admin` et
`admin`. Les principales permissions sont :

- `quotes.view`, `quotes.create`, `quotes.update` : consulter et modifier les
  demandes et leurs lignes;
- `quotes.manage_status`, `quotes.manage_items`,
  `quotes.manage_internal_notes` : contrôler les opérations spécifiques de
  suivi;
- `quotes.catalog.manage` : gérer les catégories, offres et options du
  catalogue;
- `quotes.manage_responses` : créer et envoyer des propositions commerciales
  versionnées;
- `quotes.export_csv`, `quotes.export_pdf` : autoriser les exports.

## Interfaces et routes

- Catalogue public : `GET /quotes/catalog`
- Fiche d’offre : `GET /quotes/catalog/{slug}`
- Panier : `GET /quotes/cart`
- Formulaire de demande : `GET /quotes/request`
- Gestion des demandes : `/dashboard/quotes`
- Gestion du catalogue : `/dashboard/quotes/catalog`
- Sauvegarde de la configuration : `POST /dashboard/quotes/configuration`

Les mutations sont protégées contre les requêtes CSRF et les endpoints
d’administration contrôlent les permissions côté serveur. Les pièces jointes
sont conservées dans un stockage privé et ne sont servies qu’après vérification
de l’accès au devis.

## Configuration et limites

Le dialogue du service se trouve dans
`Views/partials/dashboard/service-configurations/quotes.view.php`. Il permet
de régler les entrées publiques, les règles de saisie, les exports, la devise,
les conditions commerciales par défaut et l’adresse de notification de
l’équipe. Les identifiants de messagerie ne sont pas stockés par ce service :
configurez-les dans le framework hôte.

Les propositions envoyées sont immuables; toute modification après envoi crée
une nouvelle version. Le statut `converted` est conservé pour permettre une
intégration ultérieure, mais la conversion en commande n’est pas incluse dans
ce paquet.

## Vérification

```powershell
python tools\verify_service.py --path service-publisher-sources\services\quotes
php tests\quotes\run.php
```
