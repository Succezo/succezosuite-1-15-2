FROM php:8.5-apache

RUN apt-get update && apt-get install -y \
    libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev libavif-dev \
    libzip-dev libxml2-dev libonig-dev libcurl4-openssl-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif \
    && for extension in pdo_mysql mysqli mbstring zip xml dom curl gd; do \
         if ! php -m | grep -qx "$extension"; then \
           docker-php-ext-install -j"$(nproc)" "$extension"; \
         fi; \
       done \
    && a2enmod rewrite headers deflate expires \
    && rm -rf /var/lib/apt/lists/*

COPY . /var/www/html/
RUN mkdir -p cache uploads logs data backups \
    && mkdir -p /var/lib/bookme/media /var/lib/bookme/sessions /var/lib/bookme/rate-limits \
    && chown -R www-data:www-data /var/www/html/ /var/lib/bookme \
    && chmod 700 /var/lib/bookme/media /var/lib/bookme/sessions /var/lib/bookme/rate-limits
COPY docker/php.ini /usr/local/etc/php/conf.d/bookme.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

EXPOSE 80
CMD ["apache2-foreground"]
