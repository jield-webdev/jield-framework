ARG PHP_VERSION=8.4
FROM ghcr.io/jield-webdev/docker-repos/php${PHP_VERSION}-cli:dev

WORKDIR /app

COPY --chmod=0755 <<'SH' /usr/local/bin/jield-composer
#!/bin/sh

if [ "$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')" = 8.6 ]; then
    export COMPOSER_IGNORE_PLATFORM_REQ="${COMPOSER_IGNORE_PLATFORM_REQ:+$COMPOSER_IGNORE_PLATFORM_REQ,}php+"
fi

exec composer "$@"
SH

ENTRYPOINT ["/usr/local/bin/jield-composer"]
CMD ["install"]
