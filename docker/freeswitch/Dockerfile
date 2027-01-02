# syntax=docker/dockerfile:1

# ── Stage 1: Build spandsp3 ────────────────────────────────────────────────────
# spandsp3 is not in Debian bookworm (only 0.0.6 is available); FreeSWITCH
# 1.10.11 requires >= 3.0. Build from the FreeSWITCH project fork.
FROM debian:bookworm-slim@sha256:e67eeead736ff7bbe258ef088bff683635c561b1fcfefad0806c1df4ab49ce0e AS spandsp-builder

RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential autoconf automake libtool libtool-bin pkg-config git ca-certificates \
    libssl-dev libtiff-dev \
    && rm -rf /var/lib/apt/lists/*

# FreeSWITCH 1.10.11 calls the six-argument SpanDSP 3.0.0 V.18 API.
ADD --checksum=sha256:151bd945874f5b0c2971b6431bd753e5bd83d7ff3c799776e359d949bfae1ea5 https://codeload.github.com/freeswitch/spandsp/tar.gz/0d2e6ac65e0e8f53d652665a743015a88bf048d4 /tmp/spandsp.tar.gz
RUN mkdir /usr/src/spandsp \
    && tar -xzf /tmp/spandsp.tar.gz --strip-components=1 -C /usr/src/spandsp \
    && cd /usr/src/spandsp \
    && ./bootstrap.sh \
    && ./configure --prefix=/usr/local \
    && make -j$(nproc) \
    && make install

# ── Stage 2: Build FreeSWITCH 1.10.11 from source ─────────────────────────────
FROM debian:bookworm-slim@sha256:e67eeead736ff7bbe258ef088bff683635c561b1fcfefad0806c1df4ab49ce0e AS builder

ARG FS_VERSION=1.10.11

RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential autoconf automake libtool libtool-bin pkg-config \
    git curl ca-certificates \
    # TLS and SSL
    libssl-dev \
    # Curl (mod_curl, core HTTP)
    libcurl4-openssl-dev \
    # Regex
    libpcre3-dev \
    # SQLite (FreeSWITCH internal DB)
    libsqlite3-dev \
    # PostgreSQL (mod_pgsql, mod_cdr_pg)
    libpq-dev libpq5 \
    # Audio codecs and sound file I/O (libsndfile1-dev needed for mod_sndfile)
    libopus-dev libvpx-dev libspeex-dev libspeexdsp-dev libsndfile1-dev \
    # Command-line editing
    libedit-dev libncurses5-dev \
    # DNS (mod_lcr)
    libldns-dev \
    # Lua scripting
    liblua5.4-dev \
    # sofia-sip is built from source below (Debian bookworm has 1.12.11 — FS requires >= 1.13.17)
    # Required for sofia-sip source build: glib, gettext/autopoint
    libglib2.0-dev gettext \
    # libtiff needed by spandsp3 at link time
    libtiff-dev \
    # nasm/yasm for codec assembly optimisations
    yasm nasm \
    && rm -rf /var/lib/apt/lists/*

# Install spandsp3 from the spandsp-builder stage.
# IMPORTANT: the glob `spandsp*` only copies the top-level spandsp.h — it does NOT
# recurse into the spandsp/ subdirectory that contains telephony.h, t38_core.h, etc.
# Use two explicit COPY directives: one for the header file, one for the directory.
COPY --from=spandsp-builder /usr/local/include/spandsp.h    /usr/local/include/
COPY --from=spandsp-builder /usr/local/include/spandsp/     /usr/local/include/spandsp/
COPY --from=spandsp-builder /usr/local/lib/libspandsp*       /usr/local/lib/
COPY --from=spandsp-builder /usr/local/lib/pkgconfig/spandsp.pc /usr/local/lib/pkgconfig/
RUN ldconfig

# Build sofia-sip >= 1.13.17 from the FreeSWITCH fork.
# Debian bookworm ships 1.12.11 which FS 1.10.11's configure rejects.
ADD --checksum=sha256:0683c6a08750bd89780d8679c504b67b4c54de2e03beb62ae32c8c985562eeab https://codeload.github.com/freeswitch/sofia-sip/tar.gz/6dce59d35535e6dd3945c7b0f76dbf1ba884202d /tmp/sofia-sip.tar.gz
RUN mkdir /usr/src/sofia-sip \
    && tar -xzf /tmp/sofia-sip.tar.gz --strip-components=1 -C /usr/src/sofia-sip \
    && cd /usr/src/sofia-sip \
    && sh autogen.sh \
    && ./configure --prefix=/usr/local --disable-static \
    && make -j$(nproc) \
    && make install \
    && ldconfig \
    && rm -rf /usr/src/sofia-sip

ADD --checksum=sha256:1c157063de259070fab0a35558c36935e65efd22815c74734d0eb648e563d0d5 https://codeload.github.com/signalwire/freeswitch/tar.gz/f24064f7c9c2b939226712d3f498c17931386589 /tmp/freeswitch.tar.gz

WORKDIR /usr/src/freeswitch
RUN test "${FS_VERSION}" = 1.10.11 \
    && tar -xzf /tmp/freeswitch.tar.gz --strip-components=1

COPY patches/ /usr/src/nexvary-patches/
RUN git apply --unidiff-zero /usr/src/nexvary-patches/local-audio-hold.patch \
    && git apply /usr/src/nexvary-patches/voicemail-frame-budget.patch \
    && git apply /usr/src/nexvary-patches/freeswitch-pgsql-chunked-rows.patch \
    && printf '%s  %s\n' \
      d6c00b92f583ea7e6b1835471f3c265dd1f2cb2d8197e5c94ff03918f0078d44 src/switch_ivr_play_say.c \
      ec161b3b3d003d765d45f80774523932ba5ae6bca283986fa074a4068ad4da87 src/mod/applications/mod_voicemail/mod_voicemail.c \
      9b07f71dfbcb107bd87f07fc47e87963b752d10efafdde8f374a290b81b8ce1e src/switch_core_media.c \
      a42d1efd3dfeb563dc02b11e78ba02c59d44fb108687d8f4877765f917c0fe6e src/mod/databases/mod_pgsql/mod_pgsql.c \
      | sha256sum --check --strict

COPY modules.conf /usr/src/freeswitch/modules.conf

# automake 1.16.x (Debian bookworm) generates a malformed rebuild rule at
# Makefile:730 when src/mod/Makefile.am has "-include modules.inc" and the
# file does not yet exist. Creating it empty here prevents that bad rule.
RUN touch /usr/src/freeswitch/src/mod/modules.inc

ADD --checksum=sha256:57403f57887e9ad0b61a8c940a81eac8a84dea075a236c03e0cc6406f2ed0c36 https://files.freeswitch.org/freeswitch-sounds-en-us-callie-8000-1.0.53.tar.gz /tmp/freeswitch-sounds/
ADD --checksum=sha256:6cbf7147f50bb855c4cb2012669f3c4fa89e60cf80a91ce8080121fe8a34fdde https://files.freeswitch.org/freeswitch-sounds-music-8000-1.0.52.tar.gz /tmp/freeswitch-sounds/

RUN ./bootstrap.sh -j \
    && ./configure \
        --prefix=/usr/local \
        --with-openssl \
        --with-pgsql \
        --without-sctp \
        --enable-core-libedit-support \
        --disable-static \
    && rm src/mod/modules.inc \
    && make src/mod/modules.inc \
    && test -s src/mod/modules.inc \
    && make -j$(nproc) \
    && make install \
    && FS_SOUNDS_DIR=/tmp/freeswitch-sounds make sounds-install moh-install

# ── Stage 3: Minimal runtime image ────────────────────────────────────────────
FROM debian:bookworm-slim@sha256:e67eeead736ff7bbe258ef088bff683635c561b1fcfefad0806c1df4ab49ce0e AS runtime

LABEL org.opencontainers.image.title="NEXVARY CX FreeSWITCH"
LABEL org.opencontainers.image.version="1.10.11"
LABEL org.opencontainers.image.vendor="NEXVARY"

RUN apt-get update && apt-get install -y --no-install-recommends \
    libssl3 libcurl4 libpcre3 libsqlite3-0 \
    libpq5 \
    libopus0 libvpx7 libspeex1 libspeexdsp1 libsndfile1 \
    libedit2 libncurses6 \
    libldns3 \
    liblua5.4-0 \
    # sofia-sip-ua0 NOT from apt — built from source (1.12.11 from apt is too old)
    libglib2.0-0 \
    libtiff6 \
    curl netcat-openbsd ca-certificates gettext-base \
    && rm -rf /var/lib/apt/lists/*

# FreeSWITCH binaries and libraries from builder
COPY --from=builder /usr/local/bin/freeswitch    /usr/local/bin/freeswitch
COPY --from=builder /usr/local/bin/fs_cli        /usr/local/bin/fs_cli
COPY --from=builder /usr/local/lib/freeswitch    /usr/local/lib/freeswitch
COPY --from=builder /usr/local/lib/libfreeswitch.so* /usr/local/lib/
COPY --from=builder /usr/local/share/freeswitch  /usr/local/share/freeswitch
COPY --from=builder /usr/src/freeswitch/LICENSE /usr/share/doc/freeswitch/LICENSE
COPY --from=builder /usr/src/nexvary-patches/voicemail-frame-budget.patch /usr/share/doc/freeswitch/voicemail-frame-budget.patch
COPY --from=builder /usr/src/nexvary-patches/local-audio-hold.patch /usr/share/doc/freeswitch/nexvary-local-audio-hold.patch

COPY --from=builder /usr/src/nexvary-patches/freeswitch-pgsql-chunked-rows.patch /usr/share/doc/freeswitch/nexvary-freeswitch-pgsql-chunked-rows.patch

# spandsp3 runtime library (built from source, not in Debian)
COPY --from=spandsp-builder /usr/local/lib/libspandsp* /usr/local/lib/

# sofia-sip runtime library (built from source, Debian version is too old)
COPY --from=builder /usr/local/lib/libsofia* /usr/local/lib/

# Default configuration shipped with the image; entrypoint copies to volume on first run
COPY --from=builder /usr/local/etc/freeswitch    /usr/share/nexvary/freeswitch-defaults
RUN sed -i 's|<!--<load module="mod_callcenter"/>-->|<load module="mod_callcenter"/>|' \
        /usr/share/nexvary/freeswitch-defaults/autoload_configs/modules.conf.xml \
    && grep -q '^[[:space:]]*<load module="mod_callcenter"/>' \
        /usr/share/nexvary/freeswitch-defaults/autoload_configs/modules.conf.xml

# Our configuration overrides (applied on top of the defaults)
COPY conf/ /usr/share/nexvary/freeswitch-overrides/

# Shared group for config dir access: app container (uid 1001 nexvary) writes,
# FreeSWITCH (uid 0) owns. GID 2000 must match docker/app/Dockerfile.
RUN groupadd -g 2000 nexvary-pbx

COPY required-modules.txt /usr/share/nexvary/freeswitch-required-modules.txt

# Runtime directories
RUN mkdir -p \
        /etc/freeswitch \
        /var/log/freeswitch \
        /var/run/freeswitch \
        /var/lib/freeswitch/recordings \
        /var/lib/freeswitch/storage \
        /var/lib/freeswitch/db \
    && ldconfig \
    && freeswitch -version \
    && while IFS= read -r module; do \
        path="/usr/local/lib/freeswitch/mod/${module}.so"; \
        test -s "$path" || { echo "Missing $path" >&2; exit 1; }; \
        dependencies="$(ldd "$path")" || exit 1; \
        if printf '%s\n' "$dependencies" | grep -q 'not found'; then echo "$dependencies" >&2; exit 1; fi; \
    done < /usr/share/nexvary/freeswitch-required-modules.txt

VOLUME ["/etc/freeswitch", "/var/log/freeswitch", "/var/lib/freeswitch/recordings"]

# SIP UDP/TCP, SIP TLS, WS (mod_sofia), WSS (mod_sofia), ESL, RTP range
EXPOSE 5060/udp 5060/tcp 5061/tcp 5066/tcp 7443/tcp 8021/tcp
EXPOSE 16384-16484/udp

COPY --chmod=755 docker-entrypoint.sh /docker-entrypoint.sh

# ESL is on 127.0.0.1 (host loopback) with host networking — verify via pid file
HEALTHCHECK --interval=30s --timeout=10s --start-period=120s --retries=5 \
    CMD fs_cli -H 127.0.0.1 -P 8021 -p "${FREESWITCH_ESL_PASSWORD:-}" -x 'status' 2>/dev/null | grep -q 'UP' || exit 1

ENTRYPOINT ["/docker-entrypoint.sh"]
