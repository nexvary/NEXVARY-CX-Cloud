# Build individual targets for disposable database and service checks only.
FROM nexvary-cx-app:b44 AS php
FROM postgres:16-bookworm@sha256:13549a9e842d6c688c77087e518976f54fa998fb961eeb642e9f86ff0af27caa AS bookworm
USER root
RUN rm -f /etc/apt/sources.list.d/pgdg* && apt-get update -qq && \
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    sudo openssl libpq5 libzip4 libpng16-16 libjpeg62-turbo libfreetype6 libwebp7 \
    libonig5 libxml2 libcurl4 libicu-dev libsodium23 python3 libfcgi-bin && \
    rm -rf /var/lib/apt/lists/*
COPY --from=php /usr/local/ /usr/local/

FROM postgres:16@sha256:ecbbbb0453093dc78b6b392958709fe7a7c631c1e860f0123ef4938c2c5246ea AS trixie
USER root
RUN rm -f /etc/apt/sources.list.d/pgdg* && apt-get update -qq && \
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    sudo openssl php8.4-cli php8.4-mbstring php8.4-intl php8.4-pgsql php8.4-xml \
    php8.4-curl php8.4-zip php8.4-bcmath php8.4-gd python3 libfcgi-bin php8.4-fpm && \
    rm -rf /var/lib/apt/lists/*
