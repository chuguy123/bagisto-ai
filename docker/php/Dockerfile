FROM php:8.3-fpm-alpine

# System dependencies
RUN apk add --no-cache \
    git \
    curl \
    libpng-dev \
    libjpeg-turbo-dev \
    libwebp-dev \
    libzip-dev \
    zip \
    unzip \
    icu-dev \
    oniguruma-dev \
    imagemagick-dev \
    linux-headers \
    mariadb-dev \
    librdkafka-dev \
    $PHPIZE_DEPS

# PHP extensions
RUN docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install \
        pdo \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
        opcache \
        sockets \
        calendar \
        pdo_mysql

# Redis, Imagick, rdkafka via PECL
RUN pecl install redis imagick rdkafka \
    && docker-php-ext-enable redis imagick rdkafka \
    && apk del $PHPIZE_DEPS

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

EXPOSE 9000

# Entrypoint lives in the mounted source — changes take effect without rebuild
ENTRYPOINT ["sh", "/var/www/docker/entrypoint.sh"]
CMD ["php-fpm"]
