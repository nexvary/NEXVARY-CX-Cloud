#!/bin/bash
# Keep the signed package dependencies and the no-upgrade APT simulation identical.
nx_runtime_packages() {
  printf '%s\n' libuuid1 zlib1g libjpeg62-turbo libsqlite3-0 libopus0 libedit2 libncurses6 \
    libyaml-0-2 libxml2 libexpat1 libtiff6 libspeex1 libspeexdsp1 libsndfile1 liblua5.4-0 libpq5
  case "$1" in
    trixie) printf '%s\n' libssl3t64 libglib2.0-0t64 libcurl4t64 libasound2t64 libvpx9 libldns3t64 ;;
    bookworm) printf '%s\n' libssl3 libglib2.0-0 libcurl4 libasound2 libvpx7 libldns3 libpcre3 ;;
    *) return 1 ;;
  esac
}
