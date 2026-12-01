# Page Management

Service indépendant `page-management` — version `1.0.2`, namespace
`NM\Services\PageManagement`.

Gestion de pages publiques, templates, sections, blocs, menus, SEO et révisions.

## Dépendances

Aucun autre service installable n’est requis. Le framework hôte fournit les
utilisateurs, permissions, sessions, cache, événements, vues et base de données.
Le seeder `Database/Seeders/PermissionsSeeder.php` déclare les permissions
`pages.*` utilisées par le tableau de bord et les attribue aux rôles
super-administrateur et administrateur.

Le tableau de bord est disponible sur `/dashboard/pages`, les pages publiques
sur `/p/{slug}`. Le routage de la page d’accueil `/` reste la responsabilité du
shell du framework hôte.

Vérifier la structure :

```powershell
python tools\verify_service.py --path service-publisher-sources\services\page-management
```
