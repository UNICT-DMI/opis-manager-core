FROM php:8.3.36

USER root

WORKDIR /var/www/html

RUN apt update && apt install -y \
        libpng-dev \
        zlib1g-dev \
        libxml2-dev \
        libzip-dev \
        zip \
        curl \
        unzip \
    && docker-php-ext-configure gd \
    && docker-php-ext-install -j$(nproc) gd \
    && docker-php-ext-install pdo_mysql  \
    && docker-php-ext-install mysqli \
    && docker-php-ext-install zip \
    # without pcntl, artisan serve ignores PHP_CLI_SERVER_WORKERS
    && docker-php-ext-install pcntl \
    && docker-php-source delete

COPY . .
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

RUN chown -R www-data:www-data /var/www/html/*
RUN composer install
