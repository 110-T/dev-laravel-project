FROM php:8.4-fpm-alpine

# for Zscaler
# COPY ZscalerRootCertificate-2048-SHA256.crt /usr/local/share/ca-certificates/
# RUN echo /usr/local/share/ca-certificates/ZscalerRootCertificate-2048-SHA256.crt >> /etc/ca-certificates.conf
# RUN update-ca-certificates
# RUN cp /etc/ssl/certs/ca-certificates.crt /etc/ssl/certs/ca-certificates.crt.org
# RUN cat /usr/local/share/ca-certificates/ZscalerRootCertificate-2048-SHA256.crt >> /etc/ssl/certs/ca-certificates.crt

# Install PHP extensions
RUN apk update && apk add --no-cache \
    git \
    vim \
    less \
    icu-dev \
    oniguruma-dev \
    autoconf \
    make \
    g++ \
    gcc \
    mysql-client \
    libzip-dev \
    libpng-dev \
    freetype-dev \
    libjpeg-turbo-dev \
    imagemagick \
    imagemagick-dev \
    libheif-dev

RUN docker-php-ext-configure gd \
        --with-freetype \
    && docker-php-ext-install -j$(nproc) \
        gd \
        intl \
        mbstring \
        pdo_mysql \
        zip \
        bcmath \
    && pecl install imagick \
    && docker-php-ext-enable imagick

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

COPY ./php.ini /usr/local/etc/php/conf.d/my-php.ini
COPY ./php-fpm.conf /usr/local/etc/php-fpm.d/my-php-fpm.conf
