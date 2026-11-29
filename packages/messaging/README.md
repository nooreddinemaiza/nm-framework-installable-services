# Messaging

Conversations privées et de groupe, messages, accusés de lecture, politiques et médias.

## Dépendances

Aucun autre service installable n’est requis. Le framework hôte fournit les
comptes, groupes, rôles, sessions, permissions et la configuration du relais
temps réel. Le seeder `Database/Seeders/PermissionsSeeder.php` déclare les
permissions `conversations.*` et les attribue au super-administrateur, à
l’administrateur et au modérateur selon les droits de chacun.

Le tableau de bord est disponible sous `/dashboard/conversations`. Les médias
temporaires restent dans le stockage privé du framework; l’image de remplacement
par défaut est incluse dans les ressources du paquet.

La migration détecte les six tables de messagerie historiques déjà créées par
le framework et les réutilise sans les recréer ni les supprimer lors d’un
rollback. Un schéma partiel est signalé sans modifier les tables existantes.

Vérifier la structure :

```powershell
python tools\verify_service.py --path service-publisher-sources\services\messaging
```

Ce service est indépendant du framework. Vérifiez sa structure avec `python tools\verify_service.py --path <dossier-du-service>` puis préparez son paquet avec `python tools\publish_service.py --source <dossier-du-service>`.
