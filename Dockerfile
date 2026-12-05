FROM php:8.4-cli

# Install system dependencies and PHP extensions for PostgreSQL and Argon2id/Cryptography
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    zip \
    unzip \
    openssl \
    libssl-dev \
    libsodium-dev \
    && docker-php-ext-install pdo_pgsql pgsql sodium \
    && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy dependency manifests first for Docker layer caching
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --optimize-autoloader

# Copy application source
COPY . .
RUN composer dump-autoload --optimize

# Copy entrypoint
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Prepare writable directories owned by non-root user www-data
RUN mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache \
    storage/logs storage/keys bootstrap/cache && \
    chown -R www-data:www-data /var/www/html && \
    chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

USER www-data

EXPOSE 8000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
