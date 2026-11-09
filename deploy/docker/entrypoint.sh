#!/bin/sh
# Point d'entrée commun (web, worker, scheduler) : met en cache la configuration
# à partir des variables d'environnement injectées par Kubernetes, puis lance la commande.
set -e

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY manquante : renseignez-la dans le Secret Kubernetes." >&2
    exit 1
fi

php artisan config:cache --no-ansi -q
php artisan route:cache --no-ansi -q
php artisan view:cache --no-ansi -q
php artisan event:cache --no-ansi -q

exec "$@"
