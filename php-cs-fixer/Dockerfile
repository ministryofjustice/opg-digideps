FROM php:8.4.29-alpine3.24@sha256:b9905d52e8e714e6b2c4c05dac08428059799882d0ce68a75cccdcdf0d5df7af

# TODO Remove as temporary workaround until Alpine ships the patched package
RUN apk update && apk upgrade && apk add --upgrade "zlib==1.4-r0"

RUN apk add --no-cache curl

RUN curl -L \
    https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/releases/download/v3.95.11/php-cs-fixer.phar \
    -o /usr/local/bin/php-cs-fixer \
 && chmod +x /usr/local/bin/php-cs-fixer

WORKDIR /workdir

ENTRYPOINT ["php", "/usr/local/bin/php-cs-fixer"]
