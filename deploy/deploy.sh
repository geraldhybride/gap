#!/bin/bash
# Deploiement de GAP depuis GitHub (geraldhybride/gap, branche master).
# Copie a installer sur le serveur dans ~/g.hybride.app/deploy.sh (hors du depot clone, pour survivre a un reset).
# Usage : ~/g.hybride.app/deploy.sh
# Ne touche jamais a ~/hybride.app (Hybride Manager) ni a ~/deploy.sh (celui de Hybride Manager).
set -euo pipefail
APP="$HOME/g.hybride.app/gap"
COMPOSER="$HOME/bin/composer"
cd "$APP"

echo "==> Recuperation du code"
git fetch --quiet origin master
AVANT=$(git rev-parse HEAD)
APRES=$(git rev-parse origin/master)
if [ "$AVANT" = "$APRES" ]; then
  echo "Deja a jour ($(git log --oneline -1))."
fi

php artisan down --retry=30 >/dev/null 2>&1 || true
trap "php artisan up >/dev/null 2>&1 || true" EXIT

git reset --hard --quiet origin/master

if [ ! -f vendor/autoload.php ] || { [ "$AVANT" != "$APRES" ] && git diff --name-only "$AVANT" "$APRES" | grep -q "^composer.lock$"; }; then
  echo "==> Bibliotheques (composer install)"
  "$COMPOSER" install --no-dev --no-interaction --optimize-autoloader
fi

echo "==> Migrations"
# Configuration en cache = celle de l'ancienne version : la vider avant les migrations (0.8.0).
php artisan config:clear >/dev/null
php artisan migrate --force

if [ ! -f storage/app/geoip/dbip-country-lite.mmdb ]; then
  echo "==> Base des pays (premiere fois)"
  php artisan geoip:update || echo "Base des pays indisponible : le blocage hors France attend le prochain essai."
fi

echo "==> Caches"
php artisan optimize:clear >/dev/null
php artisan filament:assets >/dev/null
php artisan optimize >/dev/null
php artisan queue:restart >/dev/null
php artisan demandes:livrer || true

echo "==> Deploye : $(git log --oneline -1)"
