FROM php:8.2-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite

WORKDIR /var/www/project
ENV APP_SOURCE_DIR=/var/www/project/src
COPY src/ /var/www/project/src/
COPY tests/ /var/www/project/tests/
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY src/public/ /var/www/html/

EXPOSE 80
