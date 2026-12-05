# Newsletter

Version du paquet : `1.1.4`.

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
individuelles ou groupées. Les catégories sont personnalisables. Les
administrateurs peuvent ajouter un abonné après validation du consentement,
envoyer un message HTML riche à une sélection ou aux abonnés d’une période, et
consulter les statistiques quotidiennes dans une modale. L’inscription
active immédiatement les adresses syntaxiquement valides; le message public
reste un simple remerciement. Le message de bienvenue est envoyé au mieux et
son échec ne bloque pas l’inscription. La validation syntaxique ne garantit pas
que la boîte existe ou qu’elle peut recevoir des messages.

Les actions globales permettent de composer un remerciement ou une information
avec objet et contenu préremplis, puis de choisir une sélection ou une période.
Le contenu riche est assaini côté serveur et chaque courriel est envoyé
individuellement avec un lien de désinscription. L’adresse de l’expéditeur est
prise depuis le compte du pilote SMTP configuré (ou `MAIL_FROM_ADDRESS` si le
nom d’utilisateur SMTP n’est pas une adresse valide).

Les jetons ne sont jamais transmis dans une URL publique de requête. Ils sont
placés dans le fragment d'un lien et envoyés uniquement dans le corps JSON de
l'appel API, puis hachés avant stockage.

## Vérification

```powershell
php -l src\Migrations\CreateNewsletterTables.php
php -l src\Controllers\NewsletterController.php
php -l src\Services\SubscriptionService.php
```
