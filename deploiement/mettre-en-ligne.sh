#!/bin/bash
# =====================================================================
#  Mise en ligne et mises à jour sur alwaysdata.
#  À lancer dans le terminal SSH d'alwaysdata :  bash ~/smi-2026/deploiement/mettre-en-ligne.sh
# =====================================================================
set -e
cd "$HOME/smi-2026"
echo "1/5 Récupération de la dernière version depuis GitHub…"
git pull --ff-only

cd backend
echo "2/5 Installation des bibliothèques PHP (sans les outils de développement)…"
export COMPOSER_CACHE_DIR="/tmp/composer-$USER"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
rm -rf "$COMPOSER_CACHE_DIR"

if ! grep -q '^APP_KEY=base64' .env; then
  echo "   Première installation : génération de la clé de l'application"
  php artisan key:generate --force
fi

echo "3/5 Mise à jour de la base de données…"
php artisan migrate --force

echo "4/5 Optimisation…"
php artisan config:cache
php artisan route:cache
php artisan view:cache
chmod -R u+rwX storage bootstrap/cache

echo "5/5 Vérification…"
test -f public/spa/index.html && echo "   Interface en ligne : présente" || echo "   ATTENTION : public/spa/index.html manque (lancez « npm run build:enligne » sur votre PC puis poussez)"
du -sh "$HOME" 2>/dev/null | sed 's/^/   Espace utilisé : /'
echo "Terminé. Ouvrez $(grep '^APP_URL=' .env | cut -d= -f2)"
