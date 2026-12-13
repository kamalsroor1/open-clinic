# Small dev/demo image: PHP CLI + pdo_pgsql + Node (for the Vite build) + Composer.
FROM php:8.4-cli

ARG NODE_VERSION=22.20.0

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libzip-dev unzip xz-utils \
 && docker-php-ext-install pdo_pgsql pgsql zip \
 && rm -rf /var/lib/apt/lists/*

# Node from the official binary (the starter kit's Vite+ needs Node >= 22.18; Debian ships 20).
RUN curl -fsSL "https://nodejs.org/dist/v${NODE_VERSION}/node-v${NODE_VERSION}-linux-x64.tar.xz" \
  | tar -xJ -C /usr/local --strip-components=1 --exclude='*.md' --exclude='LICENSE' --exclude='share' \
 && node -v && npm -v

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

ENV HOME=/tmp \
    COMPOSER_HOME=/tmp/composer \
    npm_config_cache=/tmp/npm-cache \
    PHP_CLI_SERVER_WORKERS=4

WORKDIR /app
COPY docker/entrypoint.sh /usr/local/bin/clinic-entrypoint
RUN chmod +x /usr/local/bin/clinic-entrypoint

EXPOSE 8000
ENTRYPOINT ["clinic-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
