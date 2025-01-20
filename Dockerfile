FROM php:apache

# Enable needed extensions
RUN docker-php-ext-install pdo pdo_mysql mysqli \
    && pecl install redis \
    && docker-php-ext-enable redis \
    # Enable Apache's mod_rewrite so we can do "pretty URLs" via .htaccess
    && a2enmod rewrite

# Copy application files (including .htaccess) to the webroot
COPY src/ /var/www/html/
