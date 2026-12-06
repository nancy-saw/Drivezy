FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends $PHPIZE_DEPS libssl-dev pkg-config \
    && pecl install mongodb \
    && docker-php-ext-enable mongodb \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS libssl-dev pkg-config \
    && rm -rf /var/lib/apt/lists/*

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY apache-drivezy.conf /etc/apache2/conf-available/drivezy.conf

RUN a2enmod rewrite headers \
    && a2enconf drivezy

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

COPY . .
RUN mkdir -p /var/www/html/assets/uploads \
    && chown -R www-data:www-data /var/www/html/assets/uploads

COPY docker-entrypoint.sh /usr/local/bin/drivezy-entrypoint
RUN chmod +x /usr/local/bin/drivezy-entrypoint

EXPOSE 10000

ENTRYPOINT ["drivezy-entrypoint"]
