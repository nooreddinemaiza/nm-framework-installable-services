# Translation

Service de traduction extensible avec choix de langue par visiteur,
catalogues de fichiers namespacés et API de formatage.

## Paquet

- Identifiant : `translation`
- Namespace : `NM\Services\Translation`
- Version : `1.2.0`
- Dépendances : aucune

Le framework hôte fournit la session, le middleware, le conteneur et le contrat
`Core\Translation\TranslatorInterface`. Les ressources distribuées par ce
service restent dans `Resources/`; aucune traduction du paquet n’est placée
dans les dossiers du framework.

## Utilisation

Les appels existants restent compatibles : `trans('ui.header.search')`,
`__('ui.header.search')` et `$t('ui.header.search')`. Les catalogues d’autres
services sont résolus avec leur namespace, par exemple
`trans('quotes::quotes.request.title')`. À l’installation, leurs ressources
`Resources/lang/<locale>/` sont découvertes automatiquement.

Le service conserve les traductions d’interface en `fr-FR` et `ar-MA` et
accepte les variables `:name`. `TranslationManager` fournit également
`translatePlural()`, `formatDate()`, `formatNumber()` et `formatCurrency()`.
Les sources implémentent `TranslationSourceInterface` et s’enregistrent dans
`TranslationSourceRegistry` avec une priorité; les clés namespacées sont
isolées de celles de l’application.

Les valeurs par défaut de locale, les langues activées et les préférences de
résolution sont déclarées dans `Config/config.php` et peuvent être remplacées
dans la configuration locale `services.translation`. La variable
`APP_LOCALE` conserve la priorité sur la locale par défaut configurée.

Le dialogue « Langues et configuration » est accessible depuis
« Gestion des services » quand le service est activé. Il permet de choisir la
langue par défaut et la langue de repli; ces choix sont enregistrés dans le
stockage de configuration partagé du framework. Le sélecteur public et le
sélecteur de la barre d’administration sont rendus depuis les vues du paquet.

La préférence du visiteur est enregistrée par `POST /locale`; le jeton CSRF et
la destination de retour sont validés avant la redirection. Si l’application
hôte possède déjà cette route, le paquet la conserve au lieu d’en enregistrer
une seconde.

## Limites fonctionnelles

Cette version prépare l’API extensible et la découverte automatique des
catalogues. La traduction éditable en base, l’administration des langues et
des contenus, les imports/exports et le workflow de relecture nécessitent une
version ultérieure et ne sont pas annoncés comme disponibles. Le sélecteur
géré par le middleware hôte expose encore uniquement `fr-FR` et `ar-MA`; une
langue supplémentaire exige donc aussi un middleware hôte compatible.

## Vérification

Les tests ciblés vérifient la compatibilité des clés existantes, l’isolation
des namespaces, la résolution des clés absentes, les pluriels, le formatage et
la structure du paquet, le formulaire de configuration et la persistance de
ses choix.

```powershell
php tests\services\independent\translation\run.php
python tools\verify_service.py --path service-publisher-sources\services\translation
```
