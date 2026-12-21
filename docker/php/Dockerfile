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

# the project is mounted to /app, the backend (composer.json, public/) is in /app/backend.
# As on the web server, the REST API is the directory backend/ of the website: the document root /var/www/site
# only holds the link backend -> /app/backend/public ('/' leads to the API documentation, the frontend has its own
# dev server); .htaccess is allowed (rewrite rules + access restrictions)
RUN a2enmod rewrite \
    && mkdir -p /var/www/site \
    && ln -s /app/backend/public /var/www/site/backend \
    && sed -ri 's!/var/www/html!/var/www/site!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
    && printf 'RedirectMatch 302 ^/$ /backend/api\n' > /etc/apache2/conf-available/zz-sell-hive.conf \
    && a2enconf zz-sell-hive

COPY php.ini /usr/local/etc/php/conf.d/zz-sell-hive.ini
COPY xdebug.ini /usr/local/etc/php/conf.d/zz-xdebug.ini

# composer, phpunit and propel run in the backend folder
WORKDIR /app/backend
