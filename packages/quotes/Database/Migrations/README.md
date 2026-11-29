Les migrations créent les tables autonomes du service. La migration commerce
peut importer une fois les données Inventory si ses tables existent, sans faire
d'Inventory une dépendance d'exécution. Chaque migration doit retourner une
instance de `Core\Database\Schema\Migration`.
