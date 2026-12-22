# syntax=docker/dockerfile:1

# ---- Étape 1 : dépendances PHP (non embarquée dans l'image finale) ----
FROM composer:2 AS vendor
WORKDIR /app
# On ne copie que les fichiers de dépendances : la couche est réutilisée tant
# qu'ils ne changent pas, et le code applicatif n'entre jamais dans cette étape.
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --ignore-platform-reqs

# ---- Étape 2 : image d'exécution ----
# Correction VULN-08 (conteneur exécuté en root + image de base non minimale).
#   - `-alpine` au lieu de `php:8.2-cli` : surface d'attaque nettement réduite
#     (moins de paquets système installés, donc moins de CVE remontées par
#     `trivy image`), et image environ cinq fois plus légère.
#   - `USER www-data` : plus aucun processus en root. Une exécution de code à
#     distance dans l'application ne donne plus les droits root du conteneur,
#     et une évasion vers l'hôte devient nettement plus difficile.
FROM php:8.2-cli-alpine

# Les paquets système de l'image de base prennent du retard sur les correctifs
# Alpine entre deux publications de php:8.2-cli-alpine. Exemple rencontré ici :
# busybox 1.38.0-r9 était livré alors que le correctif de CVE-2026-124747
# (dépassement de tampon dans wget) existait déjà en 1.38.0-r12.
# On applique donc les mises à jour de sécurité au moment de la construction.
RUN apk --no-cache upgrade

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor

# Préparation effectuée en root, AVANT la bascule vers www-data.
RUN cp .env.example .env \
    && mkdir -p database storage/framework/cache storage/framework/sessions \
                storage/framework/views storage/logs bootstrap/cache \
    && touch database/database.sqlite \
    && php artisan key:generate --force \
    && php artisan package:discover --ansi \
    # Seuls les répertoires qui doivent l'être deviennent accessibles en
    # écriture à l'utilisateur d'exécution. Le code applicatif reste la
    # propriété de root et donc en lecture seule pour www-data : une écriture
    # de fichier obtenue via l'application ne peut pas modifier le code.
    && chown -R www-data:www-data storage bootstrap/cache database \
    && chmod -R u+rwX storage bootstrap/cache database

USER www-data

EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=3s --start-period=20s --retries=3 \
    CMD php -r "exit(@file_get_contents('http://127.0.0.1:8000/') === false ? 1 : 0);"
CMD ["sh", "-c", "php artisan migrate --force --seed && php artisan serve --host=0.0.0.0 --port=8000"]
