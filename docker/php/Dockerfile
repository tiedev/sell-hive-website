FROM php:8.3-apache

# system libraries for PHP extensions + tools needed by composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev \
        libicu-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd intl pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

# Xdebug for local debugging (configured in xdebug.ini, switched by the env variable XDEBUG_MODE)
RUN pecl install xdebug \
    && docker-php-ext-enable xdebug

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# serve /app/public, allow .htaccess (rewrite rules + access restrictions)
ENV APACHE_DOCUMENT_ROOT=/app/public
RUN a2enmod rewrite \
    && sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf

COPY php.ini /usr/local/etc/php/conf.d/zz-sell-hive.ini
COPY xdebug.ini /usr/local/etc/php/conf.d/zz-xdebug.ini

WORKDIR /app
