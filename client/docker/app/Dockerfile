##############################
# Stage 1: Base Composer Setup
##############################
FROM composer:2.2.30@sha256:db5a72680c556826fdf498dc16e67b55c10da56928de06929cbc431b81271efb AS composer

WORKDIR /app

COPY client/app/composer.json .
COPY client/app/composer.lock .
COPY client/app/app app
COPY client/app/config config
COPY client/app/src src
COPY common ../../common

##############################
# Stage 1a: Composer Runtime
##############################
FROM composer AS composer-runtime
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts;
RUN cp -R ./vendor/digideps/common/ ./vendor/digideps/_ \
    && rm ./vendor/digideps/common \
    && mv ./vendor/digideps/_/ ./vendor/digideps/common \
    && rm -f ./vendor/digideps/common/vendor \
    && rm -f ./vendor/digideps/common/composer.lock \
    && composer check-platform-reqs \
    && composer dump-autoload --optimize

##############################
# Stage 1b: Composer Devtools
##############################
FROM composer AS composer-devtools
RUN composer install --prefer-dist --no-interaction --no-scripts \
 && cp -R ./vendor/digideps/common/ ./vendor/digideps/_ && rm ./vendor/digideps/common && mv ./vendor/digideps/_/ ./vendor/digideps/common \
 && composer check-platform-reqs \
 && composer dump-autoload --optimize

##############################
# Stage 2: Base PHP + Shared Files
##############################
FROM php:8.4.29-fpm-alpine3.24@sha256:fc7f7fa618b5551960a95f08d65193dcd9af35eebb166ab7ffc07b34e08e4729 AS base

# TODO Remove as temporary workaround until Alpine ships the patched package
RUN apk update && apk upgrade && apk add --upgrade "zlib==1.4-r0"

WORKDIR /var/www

# Shared app assets
COPY --chown=www-data:www-data client/app/admin.env admin.env
COPY --chown=www-data:www-data client/app/frontend.env frontend.env
COPY --chown=www-data:www-data client/app/public public
COPY --chown=www-data:www-data client/app/scripts scripts
COPY --chown=www-data:www-data client/app/templates templates
COPY --chown=www-data:www-data client/app/translations translations

COPY --chown=www-data:www-data client/resources/assets assets
COPY --chown=www-data:www-data client/resources/public/ public/

COPY --chown=www-data:www-data client/docker/app/config/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY --chown=www-data:www-data client/docker/app/config/meta.json.tmpl public/meta.json.tmpl
COPY --chown=www-data:www-data client/docker/app/config/generate_parameters_yml.sh generate_parameters_yml.sh
COPY --chown=www-data:www-data client/docker/app/config/xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini

COPY --chown=www-data:www-data scripts/process_checks/check_processes.sh check_processes.sh

##############################
# Stage X: Upgrade pinned apk packages (used only as target for pinned upgrades)
##############################
FROM base AS upgrade-pinned-apk-packages
USER root
COPY client/docker/app/Dockerfile .
COPY scripts/upgrade_apk/check-apk-ver.sh .

CMD sh -c "./check-apk-ver.sh"

##############################
# Stage 2a: PHP build stage
##############################
FROM base AS php-builder

COPY --from=ghcr.io/php/pie:bin@sha256:65d91cecb73cb1fd03ae2a892d8ec76b25d34468532c0c2032afa9c412cf8b43 /pie /usr/bin/pie

RUN apk add --no-cache --virtual .build-deps \
    autoconf \
    build-base \
    gmp-dev \
    linux-headers \
    libzip-dev \
 && docker-php-ext-install pcntl zip opcache gmp calendar \
 && pie install pecl/pcov:^1.0.12 \
 && docker-php-ext-enable pcov

# Optional Xdebug
ARG REQUIRE_XDEBUG=0
RUN if [ "$REQUIRE_XDEBUG" = "1" ]; then \
      apk add --update linux-headers && \
      pie install xdebug/xdebug:^3.4 && \
      docker-php-ext-enable xdebug && \
      apk del linux-headers; \
    fi


##############################
# Stage 2b: Application
##############################
FROM base AS application

ARG LOCAL_RESOURCES=${LOCAL_RESOURCES:-"false"}

ENV TIMEOUT=60

COPY --from=php-builder /usr/local/lib/php/extensions \
                        /usr/local/lib/php/extensions
COPY --from=php-builder /usr/local/etc/php/conf.d \
                        /usr/local/etc/php/conf.d

# Dependencies
RUN apk add --no-cache \
    "gmp==6.3.0-r4" \
    "libzip==1.11.4-r2" \
    "su-exec==0.3-r0" \
    "unzip==6.0-r16" \
    "php84-pecl-igbinary==3.2.17_rc1-r0" \
    "php84-pecl-redis==6.3.0-r0" \
    "php84-pecl-imagick==3.8.1-r0" \
    "libheif==1.23.7-r0" \
    "libde265==1.1.3-r0" \
    "ffmpeg==8.1.4-r0" \
    "wget==1.25.0-r3"

# TODO Remove this once alpine upgrade available as it patches a vulnerability
RUN apk update && apk add --upgrade \
    "curl=8.23.0-r0" \
    "libcurl=8.23.0-r0"

# Cache/log dirs
RUN mkdir -p var/cache var/logs /var/log/app \
 && chown -R www-data var /var/log/app

# Pwned Passwords
COPY --chown=www-data:www-data client/docker/app/extra/commonpasswords.txt /tmp/commonpasswords.txt

ADD https://www.gov.uk/bank-holidays.json bank-holidays.json
RUN chown www-data:www-data bank-holidays.json

##############################
# Stage 3a: Runtime (production)
##############################
FROM application AS runtime

COPY --chown=www-data:www-data --from=composer-runtime /app/vendor vendor
COPY --chown=www-data:www-data --from=composer-runtime /app/app app
COPY --chown=www-data:www-data --from=composer-runtime /app/config config
COPY --chown=www-data:www-data --from=composer-runtime /app/src src
COPY --chown=www-data:www-data --from=composer-runtime /app/composer.lock composer.lock

RUN sed "s|TAG|${TAG:-latest}|" public/meta.json.tmpl > public/meta.json \
 && ./generate_parameters_yml.sh \
 && mv parameters.yml config/parameters.yml \
 && su-exec www-data php -d memory_limit=-1 app/console cache:warmup --env=prod --no-debug

COPY scripts/hardening/harden.sh /harden.sh
RUN /harden.sh www-data && rm /harden.sh

USER www-data
CMD sh -c "./check_processes.sh & exec php-fpm"

##############################
# Stage 3b: Devtools Base
##############################
FROM application AS devtools-base

COPY --chown=www-data:www-data --from=composer-devtools /app/vendor vendor
COPY --chown=www-data:www-data --from=composer-devtools /app/app app
COPY --chown=www-data:www-data --from=composer-devtools /app/config config
COPY --chown=www-data:www-data --from=composer-devtools /app/src src
COPY --chown=www-data:www-data --from=composer-devtools /app/composer.lock composer.lock

COPY --chown=www-data:www-data client/app/tests tests
COPY --chown=www-data:www-data client/app/phpstan.neon .
COPY --chown=www-data:www-data api/app/phpstan-fragment.neon .
COPY --chown=www-data:www-data client/app/phpstan-baseline.neon .

RUN sed "s|TAG|${TAG:-latest}|" public/meta.json.tmpl > public/meta.json \
 && ./generate_parameters_yml.sh \
 && mv parameters.yml config/parameters.yml \
 && su-exec www-data php -d memory_limit=-1 app/console cache:warmup

##############################
# Stage 3b1: Devtools (non-root)
##############################
FROM devtools-base AS devtools
RUN chown -R www-data:www-data var && chmod -R ug+rwX var
COPY scripts/hardening/harden.sh /harden.sh
RUN /harden.sh www-data && rm /harden.sh
USER www-data
CMD sh -c "./check_processes.sh & exec php-fpm"

##############################
# Stage 3b2: Devtools Admin (root)
##############################
FROM devtools-base AS devtools-admin
USER root
CMD sh -c "./check_processes.sh & exec php-fpm"
