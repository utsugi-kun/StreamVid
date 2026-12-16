# Image PHP untuk StreamVid.
FROM php:8.3-cli
RUN apt-get update && apt-get install -y git unzip libpng-dev libonig-dev libxml2-dev ffmpeg default-mysql-client \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
