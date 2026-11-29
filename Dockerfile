ARG PHP_VERSION=8.4
FROM ghcr.io/jield-webdev/docker-repos/php${PHP_VERSION}-cli:dev

WORKDIR /app

ENTRYPOINT ["composer"]
CMD ["install"]
