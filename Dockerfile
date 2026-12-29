# Asset derleme aşaması: Vite + Tailwind (package-lock.json gerekir).
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
COPY resources ./resources
RUN npm ci --ignore-scripts && npm run build

FROM php:8.4-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libzip-dev libicu-dev libpng-dev libonig-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip mbstring gd bcmath \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Dev bağımlılıklar dahil: konteyner içinde Pest çalıştırılabilsin.
# (.dockerignore vendor'ı build bağlamından dışlar, bu yüzden COPY . .
# kurulan vendor'ı ezmez.)
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY . .
# Host'taki public/build .dockerignore ile dışlanır; derlenen asset'ler bu aşamadan gelir.
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize \
    && mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache public/build

EXPOSE 9000
CMD ["php-fpm"]
