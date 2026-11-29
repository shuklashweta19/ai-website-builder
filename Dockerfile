# Stage 1: Build frontend assets with Node 20
FROM node:20-bookworm-slim AS frontend

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --include=dev --no-audit --no-fund

COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources

RUN npm run build

# Stage 2: PHP 8.3 CLI + Composer production dependencies + Laravel runtime
FROM php:8.3-cli

WORKDIR /app

ENV COMPOSER_ALLOW_SUPERUSER=1

# Install system dependencies and required PHP extensions
# (curl, fileinfo, mbstring, openssl are compiled into php:8.3-cli)
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libwebp-dev \
    libicu-dev \
    libzip-dev \
    zlib1g-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd intl pdo_mysql zip \
    && php -r 'foreach (["curl", "fileinfo", "gd", "intl", "mbstring", "openssl", "pdo_mysql", "zip"] as $ext) { if (! extension_loaded($ext)) { fwrite(STDERR, "Missing PHP extension: {$ext}\n"); exit(1); } }' \
    && rm -rf /var/lib/apt/lists/*

# Raise PHP upload and memory defaults for uploaded business documents/images
RUN printf "upload_max_filesize=20M\npost_max_size=128M\nmemory_limit=512M\n" > /usr/local/etc/php/conf.d/99-app.ini

# Install Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Install production PHP dependencies first for Docker layer caching
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# Copy application source and compiled Vite assets
COPY . .
COPY --from=frontend /app/public/build ./public/build

# Ensure writable Laravel runtime/storage directories and executable start.sh
RUN mkdir -p \
        storage/app/projects \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && sed -i 's/\r$//' start.sh \
    && chmod +x start.sh \
    && composer dump-autoload --optimize --no-interaction \
    && php artisan package:discover --ansi

EXPOSE 8000

CMD ["bash", "start.sh"]
