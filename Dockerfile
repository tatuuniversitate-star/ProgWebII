# Aplicația „Muzeul Virtual” într-un container reproductibil (PHP 8.4 + Apache).
FROM composer:2 AS dependente
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader

FROM php:8.4-apache
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers \
    && a2dissite 000-default
COPY docker/apache.conf /etc/apache2/sites-available/muzeu.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-muzeu.ini
RUN a2ensite muzeu

WORKDIR /var/www/html
COPY --from=dependente /app/vendor ./vendor
COPY . .
RUN mkdir -p var/log storage/uploads \
    && chown -R www-data:www-data var storage \
    && chmod -R u=rwX,g=rX,o= var storage \
    && chmod +x docker/entrypoint.sh

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s CMD php -r 'exit(@file_get_contents("http://127.0.0.1/api/v1/epoci") === false ? 1 : 0);'
ENTRYPOINT ["docker/entrypoint.sh"]
