##############################
# Stage 1: Composer Build
##############################
FROM composer:2.2.30@sha256:db5a72680c556826fdf498dc16e67b55c10da56928de06929cbc431b81271efb AS composer

WORKDIR /app

COPY api/app/composer.json .
COPY api/app/composer.lock .
COPY api/app/app app
COPY api/app/config config
COPY api/app/src src
COPY common ../../common

##############################
# Stage 1a: Composer Build with Dev Dependencies
##############################
FROM composer AS composer-runtime
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts;
RUN cp -R ./vendor/digideps/common/ ./vendor/digideps/_ \
    && rm ./vendor/digideps/common \
    && mv ./vendor/digideps/_/ ./vendor/digideps/common \
    && rm -f ./vendor/digideps/common/vendor \
    && rm -f ./vendor/digideps/common/composer.lock
RUN composer check-platform-reqs
RUN composer dump-autoload --optimize

##############################
# Stage 1b: Composer Build without Dev Dependencies
##############################
FROM composer AS composer-devtools
RUN composer install --prefer-dist --no-interaction --no-scripts;
RUN cp -R ./vendor/digideps/common/ ./vendor/digideps/_ && rm ./vendor/digideps/common && mv ./vendor/digideps/_/ ./vendor/digideps/common
RUN composer check-platform-reqs
RUN composer dump-autoload --optimize

##############################
# Stage 2: Base PHP Image
##############################
FROM php:8.4.28-fpm-alpine3.24@sha256:1c3d5f8dd7f56ae38dfaf33934c7d5f326d5291b611df1e3ea18a332d8ef9407 AS base

# TODO Remove as temporary workaround until Alpine ships the patched package
RUN apk update && apk add --upgrade "zlib==1.4-r0"

ARG LOCAL_RESOURCES=${LOCAL_RESOURCES:-"false"}

WORKDIR /var/www
EXPOSE 80
EXPOSE 443

ENV TIMEOUT=20

COPY --chown=www-data:www-data api/app/config config
COPY --chown=www-data:www-data api/app/public public
COPY --chown=www-data:www-data api/app/scripts scripts
COPY --chown=www-data:www-data api/app/api.env api.env
COPY --chown=www-data:www-data api/app/openapi openapi
COPY --chown=www-data:www-data api/app/postgres.env postgres.env
COPY --chown=www-data:www-data api/app/scripts/wait-for-db.sh wait-for-db.sh
COPY --chown=www-data:www-data api/app/scripts/run-migrations.sh run-migrations.sh

# Copy and secure health-check script
RUN mkdir /opt/scripts
COPY api/docker/app/health-check.sh /opt/scripts/health-check.sh
RUN chown www-data:www-data /opt/scripts/health-check.sh && chmod 550 /opt/scripts/health-check.sh

COPY --chown=www-data:www-data api/docker/app/config/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY --chown=www-data:www-data api/docker/app/config/generate_parameters_yml.sh generate_parameters_yml.sh
COPY --chown=www-data:www-data api/docker/app/config/xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini
COPY --chown=www-data:www-data api/docker/app/config/error-handling.ini /usr/local/etc/php/conf.d/error-handling.ini

COPY --chown=www-data:www-data scripts/process_checks/check_processes.sh /var/www/check_processes.sh

RUN mkdir certs && chmod 755 certs \
 && wget -O certs/eu-west-1-bundle.pem https://truststore.pki.rds.amazonaws.com/eu-west-1/eu-west-1-bundle.pem

RUN mkdir -p /tmp/html && mkdir -p /tmp/sql
# Create var directories
RUN mkdir -p var/cache \
    && mkdir -p var/logs \
    && mkdir -p /var/log/app \
    && chown -R www-data var \
    && chown -R www-data /var/log/app

##############################
# Stage X: Upgrade pinned apk packages (used only as target for pinned upgrades)
##############################
FROM base AS upgrade-pinned-apk-packages
USER root
COPY api/docker/app/Dockerfile .
COPY scripts/upgrade_apk/check-apk-ver.sh .

CMD sh -c "./check-apk-ver.sh"

##############################
# Stage 2a: Base PHP Builder
##############################
FROM base AS php-builder

COPY --from=ghcr.io/php/pie:bin@sha256:65d91cecb73cb1fd03ae2a892d8ec76b25d34468532c0c2032afa9c412cf8b43 /pie /usr/bin/pie

RUN apk --no-cache add \
    postgresql-dev \
    autoconf \
    build-base

RUN pie install pecl/pcov:^1.0.12 && docker-php-ext-enable pcov

RUN docker-php-ext-install pdo pdo_pgsql opcache

# Install Xdebug if directed to with build arg from docker-compose.yml
ARG REQUIRE_XDEBUG=0
RUN if [ "$REQUIRE_XDEBUG" = "1" ]; then \
    apk add --update linux-headers && \
    pie install xdebug/xdebug:^3.4 && \
    docker-php-ext-enable xdebug && \
    apk del linux-headers; \
  fi

##############################
# Stage 2a: Base PHP Application
##############################
FROM base AS application

COPY --from=php-builder /usr/local/lib/php/extensions \
                        /usr/local/lib/php/extensions
COPY --from=php-builder /usr/local/etc/php/conf.d \
                        /usr/local/etc/php/conf.d

RUN apk --no-cache add \
    "postgresql18-client==18.7-r0" \
    "openssl==3.5.9-r1" \
    "su-exec==0.3-r0" \
    "php84-pecl-igbinary==3.2.17_rc1-r0"  \
    "php84-pecl-redis==6.3.0-r0" \
    "wget==1.25.0-r3"

# TODO Remove this once alpine upgrade available as it patches a vulnerability
RUN apk update && apk add --upgrade \
    "curl=8.23.0-r0" \
    "libcurl=8.23.0-r0"

##############################
# Stage 3a: runtime image (image without test dependencies)
##############################
FROM application AS runtime
COPY --chown=www-data:www-data --from=composer-runtime /app/vendor vendor
COPY --chown=www-data:www-data --from=composer-runtime /app/app app
COPY --chown=www-data:www-data --from=composer-runtime /app/src src
COPY --chown=www-data:www-data --from=composer-runtime /app/composer.lock composer.lock

RUN ./generate_parameters_yml.sh && mv /var/www/parameters.yml /var/www/config/parameters.yml
RUN chmod 544 /var/www/wait-for-db.sh
# Pre warm cache
RUN su-exec www-data php -d memory_limit=-1 app/console cache:warmup --env=prod --no-debug

COPY scripts/hardening/harden.sh /harden.sh
RUN /harden.sh www-data && rm /harden.sh

USER www-data

CMD ["sh", "-c", "/var/www/check_processes.sh & \
    /var/www/wait-for-db.sh -h $DATABASE_HOSTNAME -p $DATABASE_PORT -t $TIMEOUT \
    && /var/www/scripts/setup_application_sql_query.sh \
    && php app/console doctrine:migrations:migrate --allow-no-migration --no-interaction \
    && /var/www/run-migrations.sh \
    && echo 'Image Target: runtime' \
    && exec php-fpm"]

##############################
# Stage 3b: devtools image (image with test dependencies)
##############################
FROM application AS devtools-base
COPY --chown=www-data:www-data --from=composer-devtools /app/vendor vendor
COPY --chown=www-data:www-data --from=composer-devtools /app/app app
COPY --chown=www-data:www-data --from=composer-devtools /app/src src
COPY --chown=www-data:www-data --from=composer-devtools /app/composer.lock composer.lock
COPY --chown=www-data:www-data api/app/tests tests
COPY --chown=www-data:www-data api/app/phpstan.neon .
COPY --chown=www-data:www-data api/app/phpstan-fragment.neon .
COPY --chown=www-data:www-data api/app/phpstan-baseline.neon .

RUN ./generate_parameters_yml.sh && mv /var/www/parameters.yml /var/www/config/parameters.yml
RUN chmod 544 /var/www/wait-for-db.sh
# Make Behat test scripts executable
RUN chmod 544 /var/www/tests/Behat/run-tests*.sh \
    && chmod 544 /var/www/tests/Behat/source-env-files.sh

# Pre warm cache
RUN su-exec www-data php -d memory_limit=-1 app/console cache:warmup

##############################
# Stage 3b1: devtools image (image with test dependencies - not admin)
##############################
FROM devtools-base AS devtools

RUN chown -R www-data:www-data /var/www/var \
 && chmod -R ug+rwX /var/www/var

COPY scripts/hardening/harden.sh /harden.sh
RUN /harden.sh www-data && rm /harden.sh
USER www-data

CMD ["sh", "-c", "/var/www/check_processes.sh & \
    /var/www/wait-for-db.sh -h $DATABASE_HOSTNAME -p $DATABASE_PORT -t $TIMEOUT \
    && /var/www/scripts/setup_application_sql_query.sh \
    && php app/console doctrine:migrations:migrate --allow-no-migration --no-interaction \
    && /var/www/run-migrations.sh \
    && echo 'Image Target: devtools' \
    && exec php-fpm"]

##############################
# Stage 3b2: devtools admin image (image with test dependencies - admin)
##############################
FROM devtools-base AS devtools-admin

USER root

CMD ["sh", "-c", "/var/www/check_processes.sh & \
    /var/www/wait-for-db.sh -h $DATABASE_HOSTNAME -p $DATABASE_PORT -t $TIMEOUT \
    && /var/www/scripts/setup_application_sql_query.sh \
    && php app/console doctrine:migrations:migrate --allow-no-migration --no-interaction \
    && /var/www/run-migrations.sh \
    && echo 'Image Target: devtools-admin' \
    && exec php-fpm"]
