# PHP-FPM image for the SFK platform (development & base for production builds).
FROM php:8.4-fpm-bookworm

ARG UID=1000
ARG GID=1000

# qpdf (Apache-2.0): rewrites uploaded 帳票 background PDFs into a form the PDF reader of the renderer understands.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev qpdf \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl bcmath zip gd opcache pcntl exif sockets \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Browser tests only (dev image; the production image docker/render has none of it): Node + Playwright's Chromium
# for pestphp/pest-plugin-browser (tests/Browser). Keep the version equal to "playwright" in package.json and to the
# plugin's own (vendor/pestphp/pest-plugin-browser/package-lock.json): newer ones quit when their stdin closes.
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
ENV PLAYWRIGHT_BROWSERS_PATH=/ms-playwright NPM_CONFIG_CACHE=/tmp/.npm
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && npx -y playwright@1.59.1 install --with-deps chromium \
    && chmod -R a+rX /ms-playwright \
    && apt-get clean && rm -rf /var/lib/apt/lists/* /root/.npm /tmp/.npm
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-platform.ini
COPY docker/php/php-fpm.conf /usr/local/etc/php-fpm.d/zz-platform.conf

# The vendor directory is the mount point of the `vendor` volume (docker-compose.yml); owned by www-data so
# composer can write it.
RUN groupmod -o -g "${GID}" www-data && usermod -o -u "${UID}" -g www-data www-data \
    && mkdir -p /var/www/html/vendor /var/www/html/node_modules \
    && chown www-data:www-data /var/www/html/vendor /var/www/html/node_modules

WORKDIR /var/www/html
USER www-data
