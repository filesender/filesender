# Production image for FileSender.
#
# One container runs nginx and php-fpm, a second one runs the maintenance
# cron, and both share the same image and the same files volume. The database
# is expected to be the mariadb service from compose.yaml or an external one.
FROM php:8.4-fpm-bookworm

ARG FILESENDER_VERSION=3.16

ENV DEBIAN_FRONTEND=noninteractive \
    FILESENDER_VERSION=${FILESENDER_VERSION}

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
        nginx \
        supervisor \
        msmtp \
        msmtp-mta \
        curl \
        ca-certificates \
        libicu-dev \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql intl

# Upstream release, pinned by the build argument so an image can be rebuilt
# for a given version without touching the compose file.
RUN mkdir -p /opt/filesender \
 && curl -fsSL "https://github.com/filesender/filesender/archive/refs/tags/${FILESENDER_VERSION}.tar.gz" \
    | tar -xz --strip-components=1 -C /opt/filesender \
 && chown -R www-data:www-data /opt/filesender \
 && mkdir -p /opt/filesender/files /opt/filesender/tmp \
 && chown www-data:www-data /opt/filesender/files /opt/filesender/tmp

COPY nginx/00-forwarded.conf /etc/nginx/conf.d/00-forwarded.conf
COPY nginx/filesender.conf /etc/nginx/conf.d/default.conf
COPY php/filesender.ini /usr/local/etc/php/conf.d/zz-filesender.ini
COPY supervisor/supervisord.conf /etc/supervisor/conf.d/filesender.conf
COPY config/render-config.php /usr/local/bin/render-config.php
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
COPY healthcheck.sh /usr/local/bin/healthcheck.sh

RUN rm -f /etc/nginx/sites-enabled/default \
 && chmod +x /usr/local/bin/entrypoint.sh /usr/local/bin/healthcheck.sh

WORKDIR /opt/filesender
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD ["healthcheck.sh"]

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["supervisord", "-n", "-c", "/etc/supervisor/supervisord.conf"]
