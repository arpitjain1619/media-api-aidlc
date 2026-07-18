FROM php:8.4-fpm-alpine

# Install system-level build dependencies
RUN apk add --no-cache \
    git \
    curl \
    zip \
    unzip \
    libpng-dev \
    oniguruma-dev \
    libxml2-dev

# Install required PHP extensions
RUN docker-php-ext-install \
    fileinfo \
    mbstring \
    pcntl \
    bcmath \
    opcache

# Install Composer 2 from official image (SECURITY-10 — pinned)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install PHP dependencies first for layer-cache efficiency
COPY composer.json composer.lock* ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

# Copy application source
COPY . .

# Run post-install scripts now that the full source is available
RUN composer run-script post-autoload-dump --no-interaction 2>/dev/null || true

# Storage and cache dirs must be writable by www-data
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

USER www-data

EXPOSE 9000

CMD ["php-fpm"]
