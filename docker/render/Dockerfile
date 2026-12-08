# Image Render de l'API DocFlow : un seul conteneur (nginx + PHP-FPM + file d'attente + planificateur), port 10000.
# Le frontend est servi par Vercel, qui relaie /api et /sanctum vers ce service (même origine pour les cookies).
# Les extensions PHP et outils OCR sont les mêmes que docker/php/Dockerfile : garder les deux listes alignées.
FROM php:8.4-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev libzip-dev libicu-dev libpng-dev libjpeg-dev libfreetype6-dev unzip git nginx \
        ocrmypdf tesseract-ocr-fra tesseract-ocr-eng poppler-utils \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip gd bcmath opcache pcntl \
    && apt-get clean && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default

COPY docker/php/php.ini /usr/local/etc/php/conf.d/docflow.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/backend

COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader
COPY backend/ ./
RUN composer dump-autoload --optimize --no-dev \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/render/nginx.conf /etc/nginx/conf.d/docflow.conf
COPY docker/render/start.sh /usr/local/bin/docflow-start
RUN chmod +x /usr/local/bin/docflow-start

EXPOSE 10000
CMD ["docflow-start"]
