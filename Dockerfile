FROM php:apache
RUN docker-php-ext-install pdo pdo_mysql mysqli 
RUN pecl install redis \
    && docker-php-ext-enable redis
COPY src/ /var/www/html/
