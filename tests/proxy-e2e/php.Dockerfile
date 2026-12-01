# PHP image for the proxy end-to-end checks; base images pinned in tests/proxy-e2e/images.env.
ARG PHP_IMAGE
ARG COMPOSER_IMAGE
ARG EXTENSION_INSTALLER_IMAGE
FROM ${COMPOSER_IMAGE} AS composer
FROM ${EXTENSION_INSTALLER_IMAGE} AS extensions

FROM ${PHP_IMAGE}
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_PROCESS_TIMEOUT=0 COMPOSER_NO_INTERACTION=1 COMPOSER_HOME=/composer

RUN echo 'Acquire::Retries "5";' > /etc/apt/apt.conf.d/80-retries \
 && apt-get update \
 && apt-get install --no-install-recommends -y git unzip ca-certificates python3 default-mysql-client \
 && rm -rf /var/lib/apt/lists/* \
 && git config --global --add safe.directory '*'

COPY --from=extensions /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql redis sodium zlib curl openssl \
 && printf 'memory_limit=-1\n' > /usr/local/etc/php/conf.d/ci-memory.ini

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /work
