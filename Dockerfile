FROM php:8.4-fpm-alpine AS base
# poppler, tesseract e catdoc leem os editais
RUN apk add --no-cache icu-libs icu-data-full libpq libzip fcgi poppler-utils tesseract-ocr tesseract-ocr-data-por catdoc \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev postgresql-dev libzip-dev linux-headers \
 && docker-php-ext-install -j4 pdo_pgsql intl zip pcntl opcache bcmath \
 && pecl install redis && docker-php-ext-enable redis \
 && apk del .build
COPY infrastructure/docker/php.ini /usr/local/etc/php/conf.d/zz-radar.ini
COPY infrastructure/docker/fpm.conf /usr/local/etc/php-fpm.d/zz-radar.conf
ENV OMP_THREAD_LIMIT=1
WORKDIR /var/www/html

FROM base AS dev
ARG UID=1000
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apk add --no-cache git && adduser -D -u ${UID} radar
ENV COMPOSER_HOME=/tmp/composer
USER radar

FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --optimize --no-dev

FROM base AS prod
RUN adduser -D -u 1000 radar
COPY infrastructure/docker/opcache-prod.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY --from=vendor --chown=radar:radar /var/www/html /var/www/html
# O volume dos editais herda este dono na primeira subida.
RUN install -d -o radar -g radar storage/app/private
USER radar
