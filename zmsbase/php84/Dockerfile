ARG COMPOSER_VERSION="2"
ARG NODE_MAJOR="26"
ARG PHP_VERSION="8.4-fpm-trixie"
# node:26-trixie digest: sha256:92161bd46fb90ae229ff170d73c37f231bb152f52d2264b72b8ac5d00c760f21

# composer version to make available in built image
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer-image

# php version to actually build
FROM php:8.4-fpm-trixie@sha256:5361cdab417e1b2b01e23634a5e093b12ad3a8c1fbcac4ee9e0e954fad2ba5d7 AS base

# bash as default shell should exit on non-zero exit-codes in piped commands
SHELL ["/bin/bash", "-o", "pipefail", "-c"]

COPY scripts/docker-apt-clean-install /usr/local/sbin/
ENV PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"

ENV DEBIAN_FRONTEND=noninteractive

# install software available by default in this image
# hadolint ignore=DL3008,DL3009
RUN docker-apt-clean-install \
        calendar \
        #coreutils \
        #debconf-utils \
        #gettext \
        git \
        wget \
        gnupg2 \
        #gosu \
        libbz2-dev \
        #libexif-dev \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        #libgif-dev \
        #libgmp-dev \
        libicu-dev \
        libjpeg-dev \
        libpng-dev \
        #libpq-dev \
        #libpspell-dev \
        #libtidy-dev \
        libwebp-dev \
        libxml2-dev \
        #libxpm-dev \
        #libxslt1-dev \
        libzip-dev \
        locales \
        msmtp \
        tzdata \
        unzip \
        zlib1g-dev \
        zip \
    && echo "tzdata tzdata/Areas select Europe" | debconf-set-selections \
    && echo "tzdata tzdata/Zones/Europe select Berlin" | debconf-set-selections \
    && rm -f /etc/localtime /etc/timezone \
    && dpkg-reconfigure -f noninteractive tzdata

ENV TZ=Europe/Berlin

# configure and install PHP extensions
RUN docker-php-ext-configure calendar \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-configure intl \
        --enable-intl \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        bz2 \
        calendar \
        #exif \
        gd \
        #gmp \
        gettext \
        intl \
        #mysqli \
        opcache \
        #pcntl \
        pdo_mysql \
        #pdo_pgsql \
        #pspell \
        soap \
        #sockets \
        #tidy \
        #xsl \
        zip \
    && rm -rf /usr/src/

FROM base AS dev

COPY scripts/ /usr/local/sbin/

# install xdebug – it is not enabled by default though, you need to add the following line to your php.ini file:
# zend_extension="/usr/local/php/modules/xdebug.so"
ARG XDEBUG_VERSION="xdebug"
RUN pecl install ${XDEBUG_VERSION}

# put composer into image
COPY --from=composer-image /usr/bin/composer /usr/bin/composer
ENV COMPOSER_NO_INTERACTION=1
ENV COMPOSER_HOME=/tmp/composer
# show ext-* and lib-* entries one may use in composer.json on this platform
#RUN COMPOSER_ALLOW_SUPERUSER=1 composer show --platform --no-plugins --no-interaction

# Add locale de_DE.UTF-8
RUN echo "de_DE.UTF-8 UTF-8" >> /etc/locale.gen && locale-gen

# Add current node version
ARG NODE_MAJOR
RUN docker-node-install node_${NODE_MAJOR}.x

# Add current Python libraries
RUN apt update && apt install -y python3 python3-click python3-colorama python3-git && \
    apt clean && rm -rf /var/lib/apt/lists/*
