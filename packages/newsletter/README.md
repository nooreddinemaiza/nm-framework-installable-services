# Newsletter

Version du paquet : `1.1.0`.

Service installable de gestion des inscriptions à une newsletter avec
activation immédiate après validation syntaxique de l’adresse, consentement,
jetons hachés, limitation de débit, journalisation, interface publique et
administration.

## Dépendances

La base de données et l’envoi d’e-mail sont intégrés au framework. Ils ne sont
pas des services indépendants installables et ne doivent pas être déclarés dans
`dependencies`. Toutes les classes PHP et les ressources JavaScript nécessaires
restent dans ce paquet. Aucune requête SQL directe n'est utilisée : les modèles
étendent `Core\Database\Model` et les opérations passent par `Core\Database\QueryBuilder`.

## Routes

- `/newsletter/confirm` : page publique de confirmation par fragment de jeton.
- `/newsletter/unsubscribe` : page publique de désinscription par fragment de jeton.
- `/api/newsletter/*` : API JavaScript des actions publiques.
- `/dashboard/newsletter` : administration des abonnés et des envois.

Le tableau de bord utilise `x-table` avec actualisation, recherche, tri par
identifiant/nom/date, filtres par statut et catégorie, sélection et actions
individuelles ou groupées. Les catégories sont personnalisables. L’inscription
active immédiatement les adresses syntaxiquement valides; le message public
reste un simple remerciement. Le message de bienvenue est envoyé au mieux et
son échec ne bloque pas l’inscription. La validation syntaxique ne garantit pas
que la boîte existe ou qu’elle peut recevoir des messages.

Les actions groupées permettent d’envoyer un remerciement, de désactiver ou de
supprimer des abonnés, ou de leur attribuer une catégorie. La notification
d’administration est limitée au message de bienvenue.

Les jetons ne sont jamais transmis dans une URL publique de requête. Ils sont
placés dans le fragment d'un lien et envoyés uniquement dans le corps JSON de
l'appel API, puis hachés avant stockage.

## Vérification

```powershell
php -l src\Migrations\CreateNewsletterTables.php
php -l src\Controllers\NewsletterController.php
php -l src\Services\SubscriptionService.php
```
