# Services installables de NM Framework

Catalogue et paquets signés permettant d’ajouter des services indépendants à NM
Framework.

Ce dépôt distribue des paquets de services ; il ne s’agit pas d’une application
autonome. Chaque paquet comprend son manifeste, son fournisseur, ses routes et,
selon le service, ses migrations, ses données initiales, ses vues, sa
configuration ou ses ressources. Le framework télécharge les paquets depuis le
catalogue, puis vérifie leur intégrité et leur signature avant de les installer
dans `services/`.

## Architecture

| Élément | Rôle |
|---|---|
| Cœur NM Framework (`Core\`) | Exécution, HTTP, base de données, migrations, sécurité, vues et registre de services. |
| Application hôte (`App\`) | Configuration de l’application, authentification et fonctionnalités métier partagées. |
| Services indépendants (`NM\Services\<Name>\`) | Fonctionnalités métier installées séparément et versionnées depuis ce catalogue. |

La base de données et la messagerie sont des capacités intégrées au framework,
pas des services installables. Un paquet qui les utilise ne dépend donc pas de
paquets `database` ou `mail` séparés.

## Services publiés

Les versions ci-dessous correspondent au catalogue consulté le **5 décembre
2026**. Consultez le [catalogue en ligne](https://nooreddinemaiza.github.io/nm-framework-installable-services/catalog/index.json)
pour connaître les versions les plus récentes.

| Identifiant | Version | Description | Dépendances | Identifiant de signature |
|---|---:|---|---|---|
| `articles` | 1.0.2 | Articles publics, catégories, statistiques de consultation et administration. | — | `hello-release-2026` |
| `cash-register` | 1.0.3 | Caisses, sessions, mouvements, paiements et remboursements. | `sales-service` | `hello-release-2026` |
| `global-search` | 1.0.4 | Recherche unifiée dans le contenu public et les données du tableau de bord. | — | `hello-release-2026` |
| `hello-world` | 1.0.0 | Exemple minimal de service avec une route de bienvenue. | — | `hello-release-2026` |
| `inventory-service` | 1.0.19 | Catalogue de produits, stocks, réservations et réductions. | — | `hello-release-2026` |
| `messaging` | 1.0.3 | Conversations privées et de groupe, messages, confirmations de lecture, règles et médias. | — | `hello-release-2026` |
| `newsletter` | 1.1.4 | Catégories d’abonnés, messages ciblés, statistiques et gestion des désabonnements. | — | `hello-release-2026` |
| `online-payments` | 1.0.1 | Fournisseurs de paiement, tentatives, notifications, rapprochements et remboursements. | `sales-service` | `hello-release-2026` |
| `page-management` | 1.0.2 | Pages publiques, modèles, sections, blocs, menus, référencement et révisions. | — | `hello-release-2026` |
| `quotes` | 1.2.0 | Offres, demandes de devis, suivi commercial et propositions versionnées. | — | `hello-release-2026` |
| `sales-service` | 1.0.2 | Applications clientes, clés d’accès, connecteurs, paniers, commandes, paiements et boutique. | `inventory-service` | `hello-release-2026` |
| `social-auth` | 1.0.4 | Connexion OAuth avec Google, Microsoft, GitHub. | — | `hello-release-2026` |
| `translation` | 1.2.1 | Traductions par espace de noms, choix de langue et formats localisés. | — | `hello-release-2026` |

Installez et activez les dépendances avant les services qui en ont besoin. Par
exemple, `inventory-service` est requis par `sales-service`, lui-même requis par
`cash-register` et `online-payments`.

## Prérequis et confiance

- Une installation compatible de NM Framework. Les paquets actuels exigent le
  framework en version 3.0.1 ou ultérieure.
- PHP 8.3 ou ultérieur pour les paquets actuels ; l’exemple `hello-world`
  accepte PHP 8.1 ou ultérieur.
- Les extensions PHP déclarées dans le manifeste de chaque paquet et, si la
  base de données de l’application l’exige, son pilote PDO.
- Le registre de services activé dans `config/service_registry.php`, avec son
  URL et une clé publique de signature explicitement approuvée.

Le catalogue publié est hébergé à l’adresse
`https://nooreddinemaiza.github.io/nm-framework-installable-services/`.
L’identifiant de signature indiqué dans le tableau est celui du manifeste de
chaque paquet. Le framework doit approuver la clé publique correspondante avant
l’installation. Ne placez jamais la clé privée de signature sur un serveur
d’application ni dans un dépôt public.

Une signature valide vérifie l’éditeur et l’intégrité du paquet ; elle ne
garantit pas que le code est sûr. Un service activé exécute du PHP dans le
processus du framework, avec les permissions du serveur de l’application.
Examinez les paquets et faites confiance à leur éditeur avant de les installer
ou de les activer.

## Installer un service

### Depuis le tableau de bord

1. Connectez-vous avec un compte super-administrateur.
2. Ouvrez **Tableau de bord → Paramètres → Services → Découvrir les services**.
3. Sélectionnez **Synchroniser le catalogue** et attendez la fin de la
   synchronisation.
4. Repérez le service, puis choisissez **Actions → Installer (désactivé)**.
5. Dans **Services installés**, exécutez **Exécuter migrations et seeders** si
   le paquet en déclare.
6. Choisissez **Activer**.

L’installation laisse le service désactivé par défaut. Un service dont les
migrations sont en attente ne peut pas être activé. Le menu d’actions propose
l’exécution des migrations uniquement pour un service installé et désactivé qui
déclare des migrations ou des seeders.

### Depuis la ligne de commande

Exécutez les commandes depuis la racine du projet framework :

```sh
php bin/console service:sync
php bin/console service:list
php bin/console service:install newsletter --migrate --enable
php bin/console service:list
```

Omettez `--migrate` si le service ne déclare ni migration ni données initiales.
La commande d’installation laisse le service désactivé, sauf si `--enable` est
indiqué. Pour synchroniser le catalogue distant avant l’installation :

```sh
php bin/console service:install newsletter --check-newer --migrate --enable
```

`service:sync` actualise uniquement le catalogue local ; cette commande
n’installe ni ne met à jour les fichiers des services. `service:list` affiche
les paquets installés et le catalogue synchronisé localement.

## Gérer les services installés

| Opération | Tableau de bord | Ligne de commande |
|---|---|---|
| Mise à jour | Dans **Services installés**, choisir **Actions → Mettre à jour** lorsqu’une mise à jour est disponible. | `php bin/console service:sync` puis `php bin/console service:update newsletter` |
| Réinstallation du paquet actuel | Aucune action de réinstallation n’est actuellement proposée dans le tableau de bord. | `php bin/console service:reinstall newsletter` |
| Activation | **Actions → Activer**. | `php bin/console service:enable newsletter` |
| Désactivation | **Actions → Désactiver**. | `php bin/console service:disable newsletter` |
| Suppression des fichiers du paquet | Désactiver le service, puis choisir **Actions → Supprimer les fichiers** et confirmer. | `php bin/console service:remove newsletter` |

Remplacez `newsletter` par l’identifiant du service à gérer.

### Mise à jour

Le tableau de bord propose **Mettre à jour** lorsque le service installé est
activé et qu’une version plus récente est disponible dans le catalogue. Si le
nouveau paquet contient des migrations de schéma, désactivez le service après
la mise à jour, exécutez ses migrations et ses données initiales, puis
réactivez-le.

La mise à jour en ligne de commande exécute les migrations en attente et les
données initiales lors de la préparation du paquet :

```sh
php bin/console service:sync
php bin/console service:update newsletter
```

Ajoutez `--check-newer` pour synchroniser le catalogue avant la mise à jour.  
L’option `--version=x.y.z` permet de choisir une version uniquement si elle
correspond à celle du catalogue synchronisé ; le catalogue expose la version
actuellement publiée. `--force` permet de réinstaller la même version, mais
pas de revenir à une version plus ancienne.

### Réinstallation

`service:reinstall` synchronise le catalogue, réinstalle le paquet publié le
plus récent, puis exécute ses migrations et ses données initiales. L’état
activé ou désactivé du service est conservé, sauf si `--enable` ou `--disable`
est indiqué :

```sh
php bin/console service:reinstall newsletter
php bin/console service:reinstall newsletter --disable
```

Les données initiales peuvent être exécutées de nouveau lors d’une
réinstallation ou d’une activation ; elles doivent donc être idempotentes.

### Activation et désactivation

La désactivation conserve les fichiers du paquet et les données en base ; elle
empêche simplement l’activation du service au prochain démarrage du framework.
L’activation vérifie que les dépendances sont installées et actives, que les
migrations sont à jour et prépare les éventuelles données initiales.

Un service ne peut pas être désactivé tant qu’un autre service actif en dépend.
Désactivez d’abord les services dépendants.

### Suppression

La suppression efface les fichiers du paquet ; elle n’annule **pas**
automatiquement ses migrations et ne supprime pas ses tables ni ses données.
Sauvegardez les données et, si nécessaire, annulez les migrations du service
avant de supprimer le paquet. Le service doit être désactivé et les services
installés qui en dépendent doivent être supprimés au préalable.

L’option CLI `--force` désactive automatiquement le service, mais ne contourne
pas les vérifications de dépendances :

```sh
php bin/console service:remove newsletter --force
```

## Migrations et retour arrière

### Exécuter les migrations du service

Dans le tableau de bord, ouvrez **Paramètres → Services**, repérez le service
installé et désactivé, puis choisissez
**Actions → Exécuter migrations et seeders**.

La commande équivalente est :

```sh
php bin/console service:migrate newsletter
```

Le service doit être installé et désactivé. La commande applique les migrations
en attente et exécute les données initiales. L’activation vérifie également
l’état des migrations et peut exécuter des données initiales.

### Annuler les migrations du service

Le tableau de bord ne propose actuellement aucune action de retour arrière.
Utilisez la commande CLI dédiée au service :

```sh
php bin/console service:disable newsletter
php bin/console service:migrate:rollback newsletter --confirm
```

L’option `--confirm` est obligatoire, car la méthode `down()` d’une migration
peut supprimer des données. La commande annule les migrations de ce service ;
elle ne rétrograde pas le paquet. Sauvegardez la base de données au préalable
et ne réactivez pas le service tant que son code installé et le schéma de la
base ne sont pas compatibles.

`php bin/console migrate:rollback --step=1` concerne les migrations de
l’application hôte ; ce n’est pas la commande de retour arrière propre à un
service.

## Contenu du dépôt

| Chemin | Contenu |
|---|---|
| `packages/<identifiant-du-service>/` | Sources des paquets de services publiés. |
| `docs/catalog/index.json` | Index du catalogue utilisé par le registre du framework. |
| `docs/catalog/services/` | Métadonnées de version, compatibilité, dépendances et paquet de chaque service. |
| Versions publiées sur GitHub | Archives ZIP signées référencées par le catalogue. |
