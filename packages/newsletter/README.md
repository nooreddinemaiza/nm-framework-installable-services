# Newsletter

Version du paquet : `1.0.0`.

Service installable de gestion des inscriptions à une newsletter avec double
opt-in, consentement, jetons hachés, limitation de débit, journalisation,
interface publique et administration.

## Dépendances

Le manifeste déclare les capacités `database` et `email`. Toutes les classes PHP
et les ressources JavaScript nécessaires au service restent dans ce paquet.
Aucune requête SQL directe n'est utilisée : les modèles étendent `Core\Database\Model`
et les opérations passent par `Core\Database\QueryBuilder`.

## Routes

- `/newsletter/confirm` : page publique de confirmation par fragment de jeton.
- `/newsletter/unsubscribe` : page publique de désinscription par fragment de jeton.
- `/api/newsletter/*` : API JavaScript des actions publiques.
- `/dashboard/newsletter` : administration des abonnés et des envois.

Les jetons ne sont jamais transmis dans une URL publique de requête. Ils sont
placés dans le fragment d'un lien et envoyés uniquement dans le corps JSON de
l'appel API, puis hachés avant stockage.

## Vérification

```powershell
php -l src\Migrations\CreateNewsletterTables.php
php -l src\Controllers\NewsletterController.php
php -l src\Services\SubscriptionService.php
php -l tools\newsletter_integration.php
```
