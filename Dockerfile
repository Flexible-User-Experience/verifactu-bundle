# Development image for the VerifactuBundle, defaults to PHP 8.4 (CI matrix supports 8.3 to 8.6)
ARG PHP_VERSION=8.4

FROM php:${PHP_VERSION}-cli-alpine

# PHP extensions required by the bundle and its development tooling:
#   - gd (with FreeType & JPEG support): legal QR code PNG image generation (endroid/qr-code & khanamiryan/qrcode-detector-decoder)
#   - intl: localization support for Symfony components
#   - mbstring: required by PHPUnit, only built where the official image does not bundle it anymore (PHP 8.6)
#   - zip: faster Composer package installations
RUN apk add --no-cache bash freetype git icu-libs libjpeg-turbo libpng libzip oniguruma unzip \
    && apk add --no-cache --virtual .build-deps ${PHPIZE_DEPS} freetype-dev icu-dev libjpeg-turbo-dev libpng-dev libzip-dev oniguruma-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd intl zip \
    && { php -m | grep -qx mbstring || docker-php-ext-install -j"$(nproc)" mbstring; } \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# The project is mounted from the host & owned by its user, so Git (which Composer relies on to guess the bundle version)
# refuses to read the repository as root unless it is told to trust it
RUN git config --system --add safe.directory /app

RUN mv "${PHP_INI_DIR}/php.ini-development" "${PHP_INI_DIR}/php.ini" \
    && { \
        echo 'date.timezone = UTC'; \
        echo 'memory_limit = 1G'; \
    } > "${PHP_INI_DIR}/conf.d/zz-verifactu-bundle.ini"

ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

CMD ["bash"]
