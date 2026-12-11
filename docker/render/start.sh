#!/bin/sh
# Démarrage sur Render : configuration, migrations, installation (références, rôles, premier administrateur),
# puis PHP-FPM, file d'attente, planificateur et nginx dans le même conteneur.
set -e
cd /var/www/backend
as_app() { su www-data -s /bin/sh -c "$1"; }

# Configuration, routes, événements et vues mis en cache : chaque requête évite de les recalculer
as_app "php artisan optimize"
as_app "php artisan migrate --force"
# Sans effet si tout est en place ; sinon le lien d'invitation de l'administrateur s'affiche dans les journaux Render
as_app 'php artisan docflow:install --admin-email="$DOCFLOW_FIRST_ADMIN_EMAIL"'

php-fpm -D
as_app "php artisan queue:work --tries=3 --max-time=3600" &
as_app "php artisan schedule:work" &
# Jeu de démonstration (DOCFLOW_DEMO_DATA=true) : chargé une seule fois, en arrière-plan pour ne pas retarder le démarrage
if [ "$DOCFLOW_DEMO_DATA" = "true" ]; then
  as_app "php artisan docflow:demo-data" &
fi
exec nginx -g 'daemon off;'
