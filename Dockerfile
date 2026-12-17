FROM php:8.2-fpm-alpine AS base

# Install system dependencies
RUN apk add --no-cache \
    bash \
    nginx \
    supervisor \
    nodejs \
    npm \
    sqlite \
    libzip-dev \
    zip \
    unzip \
    curl

# Install PHP extensions
RUN docker-php-ext-install pdo pdo_mysql zip bcmath pcntl

# Install SQLite extension
RUN apk add --no-cache sqlite-dev && docker-php-ext-install pdo_sqlite

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app-staging

# ---------- Build stage ----------
FROM base AS build

# Copy composer files first for caching
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# Copy package files for npm caching
COPY package.json package-lock.json ./
RUN npm ci

# Copy application code
COPY . .

# Complete composer setup
RUN composer dump-autoload --optimize

# Build frontend assets (ensure no dev Vite hot file is shipped)
RUN rm -f /app-staging/public/hot && npm run build

# ---------- Production stage ----------
FROM base AS production

# Copy application from build stage
COPY --from=build /app-staging /app-staging

# Remove dev files
RUN rm -rf /app-staging/node_modules /app-staging/tests

# Copy configuration files
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/custom.ini
COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

# Create required directories and set permissions
RUN mkdir -p /app-staging/storage/logs \
    /app-staging/storage/framework/sessions \
    /app-staging/storage/framework/views \
    /app-staging/storage/framework/cache \
    /app-staging/bootstrap/cache \
    /app-staging/database \
    /var/run/nginx \
    && chown -R www-data:www-data /app-staging \
    && chmod -R 775 /app-staging/storage /app-staging/bootstrap/cache /app-staging/database

# Ensure SQLite database exists
RUN touch /app-staging/database/database.sqlite \
    && chown www-data:www-data /app-staging/database/database.sqlite \
    && chmod 666 /app-staging/database/database.sqlite

WORKDIR /friction

EXPOSE 80

ENTRYPOINT ["/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
