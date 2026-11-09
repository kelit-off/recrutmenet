#!/usr/bin/env bash
# Mise à jour de l'application sur le serveur, à lancer depuis le dossier du projet
# avec l'utilisateur propriétaire des fichiers (ex. www-data ou deploy) :
#   cd /var/www/recrutement && bash deploy/deploy.sh
set -euo pipefail

cd "$(dirname "$0")/.."

php artisan down --retry=30 || true
trap 'php artisan up' EXIT

git pull --ff-only

composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci
npm run build

php artisan migrate --force
# Idempotent : crée les rôles/permissions manquants sans écraser les réglages faits dans Shield.
php artisan db:seed --class=RolesAndPermissionsSeeder --force

php artisan optimize
php artisan filament:optimize

# Les workers rechargent le nouveau code à la fin de leur job en cours.
php artisan queue:restart

echo "Déploiement terminé."
