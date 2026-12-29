#!/usr/bin/env bash
# FreeSWITCH installation module
#
# Two installation paths:
#   1. SignalWire binary repository — fast (~2 min), requires a free token.
#      Obtain one at https://id.signalwire.com/sign_up
#      Set NX_SW_TOKEN or pass --sw-token=TOKEN to the installer.
#
#   2. Source build from GitHub — no account needed, ~15-25 min build time,
#      requires ~2 GB extra disk.  Used automatically when NX_SW_TOKEN is not
#      set.  Pinned to NX_FS_BUILD_VERSION for reproducibility.
#
# Required modules verified after start: mod_sofia (SIP), mod_event_socket (ESL)

set -euo pipefail

readonly NX_FS_VERSION_MIN='1.10'
readonly NX_FS_BUILD_VERSION='v1.10.11'
readonly NX_FS_SOURCE_REVISION='f24064f7c9c2b939226712d3f498c17931386589'
readonly NX_FS_VM_PATCH_SHA256='6ab992f0144f8f88066cb0983298302324306bd329f2732bd4403b14d54d96c7'
readonly NX_FS_PATCHED_IVR_SHA256='d6c00b92f583ea7e6b1835471f3c265dd1f2cb2d8197e5c94ff03918f0078d44'
readonly NX_FS_PATCHED_VM_SHA256='ec161b3b3d003d765d45f80774523932ba5ae6bca283986fa074a4068ad4da87'
readonly NX_FS_HOLD_PATCH_SHA256='ce4fad64ec47046d9da5602ac2d78fab9b174273665182115afd1840b6928005'
readonly NX_FS_PATCHED_MEDIA_SHA256='9b07f71dfbcb107bd87f07fc47e87963b752d10efafdde8f374a290b81b8ce1e'
readonly NX_FS_PGSQL_PATCH_SHA256='474118a53b38ead60139a78dff39b22c9dbbf6ab6ebf89679f660d9494a276c0'
readonly NX_FS_PATCHED_PGSQL_SHA256='a42d1efd3dfeb563dc02b11e78ba02c59d44fb108687d8f4877765f917c0fe6e'
readonly NX_FS_GCC14_PATCH_SHA256='da3a777d33a89724b5b7d45e0b9efb01a346cf06d67e754ea65ecc9a9833c105'
readonly NX_FS_PATCHED_GCC14_SHA256='9ec805fb15f5f7c6fc308a1b13157241189bef4f70fc4a307d4ec85ff9167177'
readonly NX_FS_MODULE_MANIFEST_SHA256='e1298d8fc62ee74618c5a786d7334c85bb7136ba4bbff72c6013d9e0d0b35bdc'
readonly NX_FS_SPANDSP_REVISION='0d2e6ac65e0e8f53d652665a743015a88bf048d4'
readonly NX_FS_SPANDSP_SHA256='151bd945874f5b0c2971b6431bd753e5bd83d7ff3c799776e359d949bfae1ea5'
readonly NX_FS_SOFIA_REVISION='6dce59d35535e6dd3945c7b0f76dbf1ba884202d'
readonly NX_FS_SOFIA_SHA256='0683c6a08750bd89780d8679c504b67b4c54de2e03beb62ae32c8c985562eeab'
readonly NX_FS_PCRE_SHA256='4dae6fdcd2bb0bb6c37b5f97c33c2be954da743985369cddac3546e3218bffb8'
readonly NX_FS_VOICE_ARCHIVE='freeswitch-sounds-en-us-callie-8000-1.0.53.tar.gz'
readonly NX_FS_MOH_ARCHIVE='freeswitch-sounds-music-8000-1.0.52.tar.gz'
readonly NX_FS_VOICE_SHA256='57403f57887e9ad0b61a8c940a81eac8a84dea075a236c03e0cc6406f2ed0c36'
readonly NX_FS_MOH_SHA256='6cbf7147f50bb855c4cb2012669f3c4fa89e60cf80a91ce8080121fe8a34fdde'
readonly NX_FS_INSTALL_PREFIX='/usr/local/freeswitch'
readonly NX_FS_DEPENDENCY_PREFIX='/usr/local/freeswitch-dependencies'
readonly NX_FS_ESL_PORT=8021

# ── Entry point: Debian/Ubuntu ─────────────────────────────────────────────────

nx_install_freeswitch_debian() {
  nx_step "Installing FreeSWITCH"

  if nx_freeswitch_running; then
    nx_upgrade_source_freeswitch_identity
    nx_ok "FreeSWITCH is already installed and running"
    return
  fi

  if [[ -e /etc/freeswitch/freeswitch.xml || -e "${NX_FS_INSTALL_PREFIX}/conf/freeswitch.xml" ]]; then
    nx_fatal "An existing FreeSWITCH configuration was found. Start the existing service or use --skip-freeswitch and configure it explicitly."
  fi

  if [[ -n "${NX_SW_TOKEN:-}" ]]; then
    _nx_install_freeswitch_signalwire_debian
  else
    nx_warn "NX_SW_TOKEN not set — building FreeSWITCH ${NX_FS_BUILD_VERSION} from source."
    nx_warn "This requires ~2 GB extra disk and 15–25 minutes of build time."
    nx_install_freeswitch_from_source
  fi
}

# ── Path 1: SignalWire binary repository ──────────────────────────────────────

_nx_install_freeswitch_signalwire_debian() {
  [[ "${NX_OS_ID:-}" == debian && "${NX_OS_CODENAME:-}" == bookworm ]] ||
    nx_fatal 'The SignalWire Bookworm package path is only available on Debian 12. Use the pinned source build on Trixie.'
  nx_step "Installing FreeSWITCH via SignalWire repository"

  nx_info "Validating SignalWire token…"
  local status
  status="$(curl -sSo /dev/null -w '%{http_code}' \
    --max-time 10 \
    -u "signalwire:${NX_SW_TOKEN}" \
    "https://freeswitch.signalwire.com/repo/deb/debian-release/" 2>/dev/null || echo '000')"

  if [[ "$status" != '200' && "$status" != '301' && "$status" != '302' ]]; then
    nx_error "SignalWire token validation failed (HTTP $status)."
    nx_error "Get a free token at: https://id.signalwire.com/sign_up"
    nx_fatal "Invalid or expired SignalWire FOSS token."
  fi
  nx_ok "SignalWire token validated"

  local keyring='/usr/share/keyrings/signalwire-freeswitch-repo.gpg'
  if [[ ! -f "$keyring" ]]; then
    curl -sSL \
      --user "signalwire:${NX_SW_TOKEN}" \
      "https://freeswitch.signalwire.com/repo/deb/debian-release/signalwire-freeswitch-repo.gpg" \
      | gpg --dearmor -o "$keyring"
    chmod 644 "$keyring"
  fi

  if [[ ! -f /etc/apt/sources.list.d/freeswitch.list ]]; then
    local authconf='/etc/apt/auth.conf.d/freeswitch.conf'
    mkdir -p /etc/apt/auth.conf.d
    printf 'machine freeswitch.signalwire.com login signalwire password %s\n' \
      "$NX_SW_TOKEN" > "$authconf"
    chmod 600 "$authconf"

    printf 'deb [signed-by=%s] https://freeswitch.signalwire.com/repo/deb/debian-release/ bookworm main\n' \
      "$keyring" > /etc/apt/sources.list.d/freeswitch.list

    DEBIAN_FRONTEND=noninteractive apt-get -y -q update 2>&1 | nx_log_passthrough
  fi

  nx_spinner_start "Installing FreeSWITCH packages…"
  DEBIAN_FRONTEND=noninteractive apt-get -y -q install \
    freeswitch freeswitch-meta-codecs freeswitch-meta-conf \
    freeswitch-mod-commands freeswitch-mod-dptools freeswitch-mod-sofia \
    freeswitch-mod-event-socket freeswitch-mod-json-cdr \
    2>&1 | nx_log_passthrough
  nx_spinner_stop

  nx_prepare_managed_freeswitch /etc/freeswitch
  nx_configure_freeswitch_esl /etc/freeswitch true
  systemctl enable freeswitch --now
  nx_ok "FreeSWITCH installed via SignalWire repository"
}

# ── Path 2: Source build (no token) ───────────────────────────────────────────

nx_apply_freeswitch_patches() {
  local source_dir="$1" installer_dir patch digest media_digest pgsql_digest gcc_digest
  local pgsql=src/mod/databases/mod_pgsql/mod_pgsql.c
  installer_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
  patch="${installer_dir}/patches/local-audio-hold.patch"
  if [[ ! -f "$patch" ]]; then
    patch="${installer_dir}/../docker/freeswitch/patches/local-audio-hold.patch"
  fi
  if [[ ! -f "$patch" ]] || ! read -r digest _ < <(sha256sum "$patch") || [[ "$digest" != "$NX_FS_HOLD_PATCH_SHA256" ]]; then
    nx_fatal "The pinned FreeSWITCH hold patch is missing or has an unexpected checksum."
    return 1
  fi
  if [[ "$(git -C "$source_dir" rev-parse HEAD)" != "$NX_FS_SOURCE_REVISION" ]]; then
    nx_fatal "The FreeSWITCH source checkout is outside the pinned hold patch revision."
    return 1
  fi

  if git -C "$source_dir" diff --quiet HEAD -- src/switch_core_media.c; then
    git -C "$source_dir" apply --unidiff-zero "$patch" || return 1
  fi
  local pgsql_patch="$installer_dir/patches/freeswitch-pgsql-chunked-rows.patch"
  if [[ ! -f "$pgsql_patch" ]] || ! read -r pgsql_digest _ < <(sha256sum "$pgsql_patch") ||
     [[ "$pgsql_digest" != "$NX_FS_PGSQL_PATCH_SHA256" ]]; then
    nx_fatal "The pinned FreeSWITCH PostgreSQL patch is missing or has an unexpected checksum."
    return 1
  fi
  if git -C "$source_dir" diff --quiet HEAD -- "$pgsql"; then
    git -C "$source_dir" apply "$pgsql_patch" || return 1
  fi
  local gcc_header=src/include/test/switch_fct.h
  local gcc_patch="$installer_dir/patches/freeswitch-gcc14-test-copy.patch"
  if [[ ! -f "$gcc_patch" ]] || ! read -r gcc_digest _ < <(sha256sum "$gcc_patch") ||
     [[ "$gcc_digest" != "$NX_FS_GCC14_PATCH_SHA256" ]]; then
    nx_fatal "The pinned FreeSWITCH GCC 14 test patch has an unexpected checksum."
    return 1
  fi
  if git -C "$source_dir" diff --quiet HEAD -- "$gcc_header"; then
    git -C "$source_dir" apply "$gcc_patch" || return 1
  fi
  local vm=src/mod/applications/mod_voicemail/mod_voicemail.c ivr=src/switch_ivr_play_say.c
  local vm_patch="$installer_dir/patches/voicemail-frame-budget.patch"
  printf '%s  %s\n' "$NX_FS_VM_PATCH_SHA256" "$vm_patch" | sha256sum -c --strict - || return 1
  if git -C "$source_dir" diff --quiet HEAD -- "$vm" "$ivr"; then
    git -C "$source_dir" apply "$vm_patch" || return 1
  fi
  printf '%s  %s\n' "$NX_FS_PATCHED_IVR_SHA256" "$source_dir/$ivr" "$NX_FS_PATCHED_VM_SHA256" "$source_dir/$vm" | sha256sum -c --strict - || return 1
  if [[ "$(git -C "$source_dir" diff --name-only HEAD --)" != "$gcc_header"$'\n'"$vm"$'\n'"$pgsql"$'\n'src/switch_core_media.c$'\n'"$ivr" ]] ||
     ! read -r gcc_digest _ < <(sha256sum "$source_dir/$gcc_header") ||
     [[ "$gcc_digest" != "$NX_FS_PATCHED_GCC14_SHA256" ]] ||
     ! read -r media_digest _ < <(sha256sum "$source_dir/src/switch_core_media.c") ||
     [[ "$media_digest" != "$NX_FS_PATCHED_MEDIA_SHA256" ]] ||
     ! read -r pgsql_digest _ < <(sha256sum "$source_dir/$pgsql") ||
     [[ "$pgsql_digest" != "$NX_FS_PATCHED_PGSQL_SHA256" ]]; then
    nx_fatal "The FreeSWITCH checkout differs from the approved patched revision."
    return 1
  fi

  nx_ok "FreeSWITCH source $NX_FS_SOURCE_REVISION verified with voicemail, hold, PostgreSQL and GCC 14 test patches"
}

nx_stage_freeswitch_module_manifest() {
  local source_dir="$1" installer_dir manifest digest
  installer_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
  manifest="${installer_dir}/patches/freeswitch-modules.conf"
  if [[ ! -f "$manifest" ]]; then
    manifest="${installer_dir}/../docker/freeswitch/modules.conf"
  fi
  if [[ ! -f "$manifest" ]] || ! read -r digest _ < <(sha256sum "$manifest") ||
     [[ "$digest" != "$NX_FS_MODULE_MANIFEST_SHA256" ]]; then
    nx_fatal "The FreeSWITCH module manifest is missing or has an unexpected checksum."
    return 1
  fi
  install -m 0644 "$manifest" "$source_dir/modules.conf"
}

# A separate prefix keeps the pinned libraries out of the distribution loader paths.
nx_build_freeswitch_dependency() {
  local package="$1" revision="$2" digest="$3" build_root="$4" prefix="$5" jobs="$6"
  local archive="$build_root/$package.tgz" source="$build_root/$package"
  local -a bootstrap=(./bootstrap.sh)
  if [[ "$package" == sofia-sip ]]; then
    bootstrap=(sh autogen.sh)
  fi

  if [[ -n "${NX_PREFLIGHT_DIR:-}" ]]; then archive="$NX_PREFLIGHT_DIR/$package.tgz"; fi
  nx_fs_download_verified "https://codeload.github.com/freeswitch/$package/tar.gz/$revision" "$digest" "$archive" || return 1
  mkdir "$source" || return 1
  tar -xzf "$archive" -C "$source" --strip-components=1 || return 1
  (
    cd "$source" &&
      "${bootstrap[@]}" &&
      ./configure --prefix="$prefix" --disable-static &&
      make -j"$jobs" &&
      make install
  )
}

nx_prepare_freeswitch_source_dependencies() (
  local prefix="$1" jobs="$2" build_root
  build_root="$(mktemp -d)" || return 1
  trap 'rm -rf -- "$build_root"' EXIT
  nx_build_freeswitch_dependency spandsp "$NX_FS_SPANDSP_REVISION" "$NX_FS_SPANDSP_SHA256" "$build_root" "$prefix" "$jobs" &&
    nx_build_freeswitch_dependency sofia-sip "$NX_FS_SOFIA_REVISION" "$NX_FS_SOFIA_SHA256" "$build_root" "$prefix" "$jobs"
)

nx_remove_empty_freeswitch_build_artifacts() {
  local source_dir="$1"
  local vpx_dir="$source_dir/libs/libvpx"
  # An interrupted compiler can leave an empty target that make sees as current.
  # The parent make only rebuilds the archive and its consuming library when requested.
  if [[ -d "$vpx_dir" && -n "$(find "$vpx_dir" -type f -name '*.o' -size 0 -print -quit)" ]]; then
    rm -f -- "$vpx_dir/libvpx.a" "$source_dir/libfreeswitch.la"
  fi
  find "$source_dir" -type f \( -name '*.o' -o -name '*.lo' -o -name '*.a' \) -size 0 -delete
}

nx_fs_build_packages() {
  printf '%s\n' build-essential pkg-config libtool-bin autoconf automake cmake git curl ca-certificates gettext \
    uuid-dev zlib1g-dev libjpeg-dev libsqlite3-dev libssl-dev libglib2.0-dev \
    libopus-dev libedit-dev libncurses-dev libyaml-dev libxml2-dev \
    libcurl4-openssl-dev libexpat1-dev libtiff-dev \
    libspeex-dev libspeexdsp-dev libsndfile1-dev libasound2-dev \
    python3-dev liblua5.4-dev libpq-dev libvpx-dev libldns-dev nasm yasm
  if [[ "${NX_OS_CODENAME:-}" == trixie ]]; then
    printf '%s\n' bzip2
  else
    printf '%s\n' libpcre3-dev
  fi
}

nx_fs_memory_kib() {
  local memory limit path directory=/sys/fs/cgroup
  memory=$(awk '/^MemTotal:/ { print $2 }' /proc/meminfo)
  path=$(awk '/^0::\// { print substr($0, 4); exit }' /proc/self/cgroup)
  if [[ "$path" == /* && "$path" != */../* && "$path" != */.. ]]; then
    directory+="${path%/}"
  fi
  # A systemd session can inherit a stricter limit from any parent slice.
  while :; do
    if [[ -r "$directory/memory.max" ]] && read -r limit < "$directory/memory.max" &&
       [[ "$limit" =~ ^[0-9]+$ ]] && (( limit / 1024 < memory )); then
      memory=$((limit / 1024))
    fi
    [[ "$directory" != /sys/fs/cgroup ]] || break
    directory="${directory%/*}"
  done
  printf '%s\n' "$memory"
}

nx_fs_build_jobs() {
  local ram="$1" cpus="$2"
  local jobs=1
  (( ram < 3800000 || cpus < 2 )) || jobs=2
  (( ram < 7800000 || cpus < 4 )) || jobs=4
  printf '%s\n' "$jobs"
}

nx_fs_download_verified() {
  local url="$1" digest="$2" file="$3"
  if [[ ! -s "$file" ]]; then
    curl --disable --fail --silent --show-error --location --proto '=https' --proto-redir '=https' \
      --retry 2 --connect-timeout 10 --max-time 180 --output "$file" "$url" || return 1
  fi
  printf '%s  %s\n' "$digest" "$file" | sha256sum --check --strict --status
}

nx_fs_prefetch() {
  local directory="$1"
  if [[ "${NX_OS_CODENAME:-}" == trixie ]]; then
    nx_fs_download_verified https://ftp.exim.org/pub/pcre/pcre-8.45.tar.bz2 \
      "$NX_FS_PCRE_SHA256" "$directory/pcre-8.45.tar.bz2" ||
      nx_fatal 'FreeSWITCH PCRE 8.45 source download or SHA-256 verification failed.'
  fi
  nx_fs_download_verified "https://codeload.github.com/freeswitch/spandsp/tar.gz/$NX_FS_SPANDSP_REVISION" \
    "$NX_FS_SPANDSP_SHA256" "$directory/spandsp.tgz" ||
    nx_fatal 'FreeSWITCH SpanDSP download or SHA-256 verification failed.'
  nx_fs_download_verified "https://codeload.github.com/freeswitch/sofia-sip/tar.gz/$NX_FS_SOFIA_REVISION" \
    "$NX_FS_SOFIA_SHA256" "$directory/sofia-sip.tgz" ||
    nx_fatal 'FreeSWITCH Sofia-SIP download or SHA-256 verification failed.'
  nx_fs_download_verified "https://files.freeswitch.org/$NX_FS_VOICE_ARCHIVE" \
    "$NX_FS_VOICE_SHA256" "$directory/$NX_FS_VOICE_ARCHIVE" ||
    nx_fatal 'FreeSWITCH voice prompts download or SHA-256 verification failed.'
  nx_fs_download_verified "https://files.freeswitch.org/$NX_FS_MOH_ARCHIVE" \
    "$NX_FS_MOH_SHA256" "$directory/$NX_FS_MOH_ARCHIVE" ||
    nx_fatal 'FreeSWITCH hold music download or SHA-256 verification failed.'
}

nx_fs_build_pcre() (
  local archive="$1" jobs="$2" scratch
  scratch=$(mktemp -d) || return 1
  trap 'rm -rf -- "$scratch"' EXIT
  printf '%s  %s\n' "$NX_FS_PCRE_SHA256" "$archive" | sha256sum --check --strict --status &&
    tar -xjf "$archive" -C "$scratch" --strip-components=1 &&
    cd "$scratch" &&
    ./configure --prefix="$NX_FS_DEPENDENCY_PREFIX" --enable-static --disable-shared \
      --with-pic --enable-utf --enable-unicode-properties &&
    make -j"$jobs" && make install
)

nx_fs_checkout_source() {
  local source_dir="$1"
  if git -C "$source_dir" rev-parse --verify --quiet 'HEAD^{commit}' >/dev/null 2>&1; then
    nx_info "FreeSWITCH source already present at $source_dir"
    return 0
  fi
  nx_spinner_start "Cloning FreeSWITCH ${NX_FS_BUILD_VERSION}…"
  if ! git init --quiet "$source_dir" ||
     ! git -C "$source_dir" fetch --depth=1 --quiet https://github.com/signalwire/freeswitch.git \
       "$NX_FS_SOURCE_REVISION" 2>&1 | nx_log_passthrough ||
     ! git -C "$source_dir" checkout --quiet --detach FETCH_HEAD; then
    nx_spinner_stop
    nx_fatal 'The pinned FreeSWITCH source checkout failed. Verify HTTPS access and retry the same release.'
  fi
  nx_spinner_stop
}

nx_install_freeswitch_from_source() {
  nx_step "Building FreeSWITCH ${NX_FS_BUILD_VERSION} from source"
  unset MAKEFLAGS MFLAGS GNUMAKEFLAGS

  local -a build_packages
  mapfile -t build_packages < <(nx_fs_build_packages)
  if [[ -z "${NX_FRESH_DIR:-}" ]]; then
    DEBIAN_FRONTEND=noninteractive apt-get -o Acquire::Retries=3 -y -q --no-install-recommends \
      install "${build_packages[@]}" 2>&1 | nx_log_passthrough
  fi

  local ram jobs
  ram=$(nx_fs_memory_kib)
  jobs=$(nx_fs_build_jobs "$ram" "$(nproc)")
  nx_info "FreeSWITCH build workers: $jobs (effective memory ${ram} KiB)"
  if [[ "${NX_OS_CODENAME:-}" == trixie && ! -f "$NX_FS_DEPENDENCY_PREFIX/lib/pkgconfig/libpcre.pc" ]]; then
    nx_step "Building private PCRE 8.45"
    local pcre_archive="${NX_PREFLIGHT_DIR:-}/pcre-8.45.tar.bz2"
    if [[ ! -s "$pcre_archive" ]]; then
      nx_fatal "The verified Trixie PCRE source must be staged by the fresh preflight."
    fi
    (umask 022; nx_fs_build_pcre "$pcre_archive" "$jobs") 2>&1 | nx_log_passthrough ||
      nx_fatal "Pinned PCRE 8.45 build failed."
  fi
  nx_step "Building pinned SpanDSP and Sofia-SIP libraries"
  (umask 022; nx_prepare_freeswitch_source_dependencies "$NX_FS_DEPENDENCY_PREFIX" "$jobs") 2>&1 | nx_log_passthrough ||
    nx_fatal "Pinned SpanDSP or Sofia-SIP build failed."
  local PKG_CONFIG_PATH="$NX_FS_DEPENDENCY_PREFIX/lib/pkgconfig${PKG_CONFIG_PATH:+:$PKG_CONFIG_PATH}"
  local LDFLAGS="${LDFLAGS:+$LDFLAGS }-Wl,-rpath,$NX_FS_DEPENDENCY_PREFIX/lib"
  export PKG_CONFIG_PATH LDFLAGS

  # Dedicated system user (non-root, no login)
  if ! id freeswitch &>/dev/null; then
    useradd --system --user-group --home-dir "${NX_FS_INSTALL_PREFIX}" \
      --no-create-home --shell /usr/sbin/nologin \
      --comment 'FreeSWITCH softswitch' freeswitch
  fi

  local src_dir='/usr/src/freeswitch-build'
  nx_fs_checkout_source "$src_dir"
  nx_apply_freeswitch_patches "$src_dir"
  nx_stage_freeswitch_module_manifest "$src_dir"
  nx_remove_empty_freeswitch_build_artifacts "$src_dir"

  pushd "${src_dir}" > /dev/null

  nx_spinner_start "Bootstrapping FreeSWITCH…"
  touch src/mod/modules.inc
  ./bootstrap.sh 2>&1 | nx_log_passthrough
  nx_spinner_stop

  nx_spinner_start "Configuring FreeSWITCH…"
  ./configure \
    --prefix="${NX_FS_INSTALL_PREFIX}" --disable-fhs \
    --with-openssl --with-pgsql --without-sctp --enable-core-libedit-support --disable-static \
    2>&1 | nx_log_passthrough
  nx_spinner_stop

  nx_spinner_start "Compiling FreeSWITCH (this takes ~15–25 minutes)…"
  rm src/mod/modules.inc
  make src/mod/modules.inc 2>&1 | nx_log_passthrough
  test -s src/mod/modules.inc
  if [[ "${NX_VERBOSE:-}" == '1' || -z "${INSTALLER_LOG:-}" ]]; then
    make -j"$jobs"
  elif ! make -j"$jobs" >> "$INSTALLER_LOG" 2>&1; then
    nx_spinner_stop
    nx_fatal "FreeSWITCH compilation failed. See $INSTALLER_LOG."
  fi
  nx_spinner_stop
  popd > /dev/null

  nx_install_built_freeswitch "$src_dir"
}

nx_fs_published_for_run() {
  local marker="$NX_FS_INSTALL_PREFIX/.nexvary-source"
  [[ -f "$marker" && ! -L "$marker" && -O "$marker" &&
     "$(<"$marker")" == "$NX_FS_SOURCE_REVISION" &&
     -x "$NX_FS_INSTALL_PREFIX/bin/freeswitch" ]]
}

nx_fs_publish_fresh() (
  local source_dir="$1" staging prefix
  umask 022
  [[ ! -e "$NX_FS_INSTALL_PREFIX" && ! -L "$NX_FS_INSTALL_PREFIX" ]] ||
    nx_fatal 'An existing FreeSWITCH runtime cannot be replaced by fresh installation.'
  staging=$(mktemp -d /usr/local/.nexvary-freeswitch.XXXXXX)
  trap 'rm -rf -- "$staging"' EXIT
  prefix="$staging$NX_FS_INSTALL_PREFIX"
  cd "$source_dir"
  make install DESTDIR="$staging" 2>&1 | nx_log_passthrough
  local voice_archive="$NX_PREFLIGHT_DIR/$NX_FS_VOICE_ARCHIVE"
  local hold_archive="$NX_PREFLIGHT_DIR/$NX_FS_MOH_ARCHIVE"
  printf '%s  %s\n' "$NX_FS_VOICE_SHA256" "$voice_archive" "$NX_FS_MOH_SHA256" "$hold_archive" |
    sha256sum --check --strict --status || nx_fatal 'The staged FreeSWITCH audio archives failed verification.'
  install -d -m 0755 "$prefix/sounds"
  tar -xzf "$voice_archive" --no-same-owner --no-same-permissions -C "$prefix/sounds"
  tar -xzf "$hold_archive" --no-same-owner --no-same-permissions -C "$prefix/sounds"
  [[ -d "$prefix/sounds/en/us/callie" && -d "$prefix/sounds/music/8000" ]] ||
    nx_fatal 'The staged FreeSWITCH audio directories are missing.'
  local module
  for module in mod_sofia mod_event_socket mod_pgsql mod_xml_cdr mod_loopback mod_spandsp; do
    [[ -r "$prefix/mod/$module.so" ]] || nx_fatal "The staged FreeSWITCH runtime lacks $module."
  done
  [[ -x "$prefix/bin/freeswitch" && -r "$prefix/conf/freeswitch.xml" ]] ||
    nx_fatal 'The staged FreeSWITCH runtime did not pass layout validation.'
  printf '%s\n' "$NX_FS_SOURCE_REVISION" > "$prefix/.nexvary-source"
  mv -T -- "$prefix" "$NX_FS_INSTALL_PREFIX"
)

nx_install_built_freeswitch() {
  local source_dir="$1"
  nx_spinner_start "Installing FreeSWITCH to ${NX_FS_INSTALL_PREFIX}…"
  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    nx_fs_publish_fresh "$source_dir"
  else
    pushd "$source_dir" > /dev/null
    (umask 022; make install) 2>&1 | nx_log_passthrough
    make sounds-install moh-install 2>&1 | nx_log_passthrough
    popd > /dev/null
  fi
  nx_spinner_stop
  nx_activate_built_freeswitch
}

nx_enable_fax_module() {
  local file="$1"
  [[ -f "$file" && ! -L "$file" ]] || return 1
  if ! grep -Eq '^[[:space:]]*<load module="mod_spandsp"[[:space:]]*/>' "$file"; then
    sed -i '/^[[:space:]]*<\/modules>/i\    <load module="mod_spandsp"/>' "$file" || return 1
  fi
  grep -Eq '^[[:space:]]*<load module="mod_spandsp"[[:space:]]*/>' "$file"
}

nx_activate_built_freeswitch() {
  # Keep executables and libraries owned by root. Only runtime paths are writable.
  local directory
  for directory in run log db recordings storage; do
    install -d -o freeswitch -g freeswitch -m 0750 "$NX_FS_INSTALL_PREFIX/$directory"
  done

  ln -sf "${NX_FS_INSTALL_PREFIX}/bin/freeswitch" /usr/local/bin/freeswitch 2>/dev/null || true
  ln -sf "${NX_FS_INSTALL_PREFIX}/bin/fs_cli"     /usr/local/bin/fs_cli     2>/dev/null || true

  nx_prepare_managed_freeswitch "${NX_FS_INSTALL_PREFIX}/conf"
  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    nx_enable_fax_module "$NX_FS_INSTALL_PREFIX/conf/autoload_configs/modules.conf.xml" ||
      nx_fatal 'Cannot enable the FreeSWITCH fax module.'
    [[ -x /usr/bin/gs && -x /usr/bin/tiff2pdf ]] || nx_fatal 'The fax document converters are missing.'
    local fax_root=/var/lib/nexvary-fax
    if [[ -e "$fax_root" || -L "$fax_root" ]]; then
      [[ -d "$fax_root" && ! -L "$fax_root" && "$(stat -c '%U:%G:%a' "$fax_root")" == root:nexvary-pbx:2770 ]] ||
        nx_fatal 'Unexpected native fax storage owner, mode or path.'
    else
      install -d -o root -g nexvary-pbx -m 2770 "$fax_root"
    fi
    setfacl -m d:u::rwx,d:g::rwx,d:o::--- "$fax_root"
  fi
  sed -i 's|<!--<load module="mod_callcenter"/>-->|<load module="mod_callcenter"/>|' \
    "${NX_FS_INSTALL_PREFIX}/conf/autoload_configs/modules.conf.xml"
  _nx_write_freeswitch_systemd_unit
  nx_configure_freeswitch_esl "${NX_FS_INSTALL_PREFIX}/conf" true

  systemctl daemon-reload
  systemctl enable freeswitch --now
  sleep 5

  nx_ok "FreeSWITCH ${NX_FS_BUILD_VERSION} built and installed to ${NX_FS_INSTALL_PREFIX}"
}

_nx_write_freeswitch_systemd_unit() {
  cat > /etc/systemd/system/freeswitch.service <<SERVICE
[Unit]
Description=FreeSWITCH ${NX_FS_BUILD_VERSION} Softswitch (source build)
Documentation=https://developer.signalwire.com/freeswitch/FreeSWITCH-Explained/
After=network.target postgresql.service redis-server.service
Wants=network.target

[Service]
Type=simple
User=freeswitch
Group=freeswitch
SupplementaryGroups=nexvary-pbx
ExecStartPre=+/bin/mkdir -p ${NX_FS_INSTALL_PREFIX}/run ${NX_FS_INSTALL_PREFIX}/log
ExecStartPre=+/bin/chown -R freeswitch:freeswitch ${NX_FS_INSTALL_PREFIX}/run ${NX_FS_INSTALL_PREFIX}/log
ExecStart=${NX_FS_INSTALL_PREFIX}/bin/freeswitch -nc -nonat -nf
ExecReload=/bin/kill -HUP \$MAINPID
ExecStop=${NX_FS_INSTALL_PREFIX}/bin/freeswitch -stop
Restart=on-failure
RestartSec=10
LimitNOFILE=65535
LimitNPROC=65535

[Install]
WantedBy=multi-user.target
SERVICE
}

nx_upgrade_source_freeswitch_identity() {
  local unit=/etc/systemd/system/freeswitch.service
  local dropin="${unit}.d/90-nexvary-pbx-identity.conf" content
  grep -Fxq "ExecStart=${NX_FS_INSTALL_PREFIX}/bin/freeswitch -u freeswitch -g freeswitch -nc -nonat -nf" "$unit" 2>/dev/null || return 0
  grep -Fxq 'FREESWITCH_MANAGE_TENANT_XML=true' /etc/nexvary/freeswitch.conf 2>/dev/null || return 0

  # Let systemd set the runtime identity. FreeSWITCH's own privilege drop clears
  # supplementary groups and loses read access to the managed tenant directory.
  content=$(cat <<SERVICE
[Service]
User=freeswitch
Group=freeswitch
SupplementaryGroups=nexvary-pbx
ExecStart=
ExecStart=${NX_FS_INSTALL_PREFIX}/bin/freeswitch -nc -nonat -nf
SERVICE
  )
  if [[ -f "$dropin" && "$(<"$dropin")" == "$content" ]]; then return 0; fi

  install -d -o root -g root -m 0755 "$(dirname -- "$dropin")"
  printf '%s\n' "$content" > "$dropin"
  chmod 0644 "$dropin"
  systemctl daemon-reload
  nx_info "Restarting the managed FreeSWITCH service with its PBX configuration group."
  systemctl restart freeswitch
}

# ── CentOS Stream installation (token required) ───────────────────────────────

nx_install_freeswitch_centos() {
  nx_step "Installing FreeSWITCH via SignalWire repository"

  if nx_freeswitch_running; then
    nx_ok "FreeSWITCH is already installed and running"
    return
  fi

  if [[ -z "${NX_SW_TOKEN:-}" ]]; then
    nx_fatal "CentOS/RHEL FreeSWITCH installation requires a SignalWire FOSS token (NX_SW_TOKEN)."
  fi

  local stream="${NX_OS_VERSION:-9}"
  local repofile="/etc/yum.repos.d/freeswitch.repo"

  if [[ ! -f "$repofile" ]]; then
    local keyurl="https://freeswitch.signalwire.com/repo/rpm/centos-release/SW_Repo_Key.gpg"
    rpm --import "$keyurl" 2>/dev/null || true

    cat > "$repofile" <<EOF
[freeswitch]
name=FreeSWITCH SignalWire Repo
baseurl=https://signalwire:${NX_SW_TOKEN}@freeswitch.signalwire.com/repo/rpm/centos-release/
enabled=1
gpgcheck=1
gpgkey=$keyurl
EOF
    chmod 600 "$repofile"
  fi

  nx_spinner_start "Installing FreeSWITCH packages…"
  dnf -y -q install freeswitch freeswitch-meta-codecs freeswitch-config-vanilla \
    2>&1 | nx_log_passthrough
  nx_spinner_stop

  nx_configure_freeswitch_esl
  systemctl enable freeswitch --now
  nx_ok "FreeSWITCH installed"
}

# Called only for a FreeSWITCH installation created by this installer.
nx_prepare_managed_sofia_profiles() {
  local conf="$1" directory="$1/sip_profiles/nexvary"
  local loader="$1/sip_profiles/90-nexvary-managed-profiles.xml" staged

  [[ ! -L "$conf/sip_profiles" && ! -L "$directory" && ! -L "$loader" ]] ||
    nx_fatal "Managed Sofia profile paths must not be symbolic links."
  install -d -o root -g nexvary-pbx -m 2770 "$directory"
  staged=$(mktemp "$conf/sip_profiles/.nexvary-sofia.XXXXXX")
  printf '%s\n' '<include>' '  <X-PRE-PROCESS cmd="include" data="nexvary/*.xml"/>' '</include>' > "$staged"
  if [[ -e "$loader" ]] && ! cmp -s "$loader" "$staged"; then
    rm -f -- "$staged"
    nx_fatal "An operator-defined Sofia profile loader already exists at $loader."
  fi
  chmod 0644 "$staged"
  mv -fT -- "$staged" "$loader"
}

nx_prepare_managed_freeswitch() {
  local conf="$1" profile="${1}/sip_profiles/internal.xml"
  local dir demo_password
  [[ -f "$profile" && ! -L "$profile" ]] || nx_fatal "The standalone internal SIP profile is missing."
  if ! getent group nexvary-pbx >/dev/null; then
    groupadd --system nexvary-pbx
  fi
  usermod -a -G nexvary-pbx freeswitch
  usermod -a -G nexvary-pbx "$NX_APP_USER"

  if [[ "$conf" == "$NX_FS_INSTALL_PREFIX/conf" ]]; then
    nx_allow_pbx_group_traversal "$NX_FS_INSTALL_PREFIX"
  fi
  nx_allow_pbx_group_traversal "$conf" "$conf/sip_profiles"

  while IFS= read -r dir; do
    [[ ! -L "$conf/$dir" ]] || nx_fatal "Cannot use a symbolic link for a managed FreeSWITCH directory."
    mkdir -p "$conf/$dir"
    chgrp nexvary-pbx "$conf/$dir"
    chmod 2770 "$conf/$dir"
  done < <(nx_managed_pbx_directories)
  nx_prepare_managed_sofia_profiles "$conf"
  sed -i \
    -e '/^[[:space:]]*<param name="force-register-domain"/d' \
    -e '/^[[:space:]]*<param name="force-register-db-domain"/d' \
    -e '/^[[:space:]]*<param name="force-subscription-domain"/d' \
    -e 's/<param name="auth-calls"[^>]*>/<param name="auth-calls" value="true"\/>/' \
    "$profile"
  grep -Eq '^[[:space:]]*<param name="auth-calls" value="true"/>' "$profile" ||
    nx_fatal "The standalone internal SIP profile must require authentication."

  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    # The vanilla WebSocket listeners have no managed SIP certificate on a fresh host.
    # Sofia cannot start the IPv4 SIP profile when the default WSS listener fails.
    sed -i -E '/^[[:space:]]*<param name="ws-binding"[[:space:]]+value=":5066"[[:space:]]*\/>/d;
               /^[[:space:]]*<param name="wss-binding"[[:space:]]+value=":7443"[[:space:]]*\/>/d' "$profile"
  fi

  # The upstream sample users share this password. Replace the shipped value
  # before the first listener starts so a fresh server accepts no known demo credentials.
  if [[ -f "$conf/vars.xml" ]] && grep -Fq 'data="default_password=1234"' "$conf/vars.xml"; then
    demo_password="$(openssl rand -hex 24)"
    sed -i "s|data=\"default_password=1234\"|data=\"default_password=$demo_password\"|" "$conf/vars.xml"
    chmod 0640 "$conf/vars.xml"
    chgrp freeswitch "$conf/vars.xml"
  fi

  # A standalone LAN installation must start even when the public STUN service
  # is unavailable. Preserve any addresses explicitly set by the operator.
  if [[ -f "$conf/vars.xml" ]]; then
    sed -i -E \
      's|cmd="stun-set" data="(external_(rtp\|sip)_ip)=stun:stun\.freeswitch\.org"|cmd="set" data="\1=auto"|' \
      "$conf/vars.xml"
  fi
}

# ── Configure ESL (loopback, strong password, root-only secrets) ──────────────

nx_configure_freeswitch_esl() {
  # Locate the ESL config — package install uses /etc/freeswitch/,
  # source build uses ${NX_FS_INSTALL_PREFIX}/conf/
  local esl_conf
  local fs_dir="${1:-}" manage_tenants="${2:-false}"
  if [[ -n "$fs_dir" && -f "$fs_dir/autoload_configs/event_socket.conf.xml" ]]; then
    esl_conf="$fs_dir/autoload_configs/event_socket.conf.xml"
  elif [[ -n "$fs_dir" ]]; then
    nx_fatal "The standalone Event Socket configuration is missing."
  elif [[ -f '/etc/freeswitch/autoload_configs/event_socket.conf.xml' ]]; then
    esl_conf='/etc/freeswitch/autoload_configs/event_socket.conf.xml'
  elif [[ -f "${NX_FS_INSTALL_PREFIX}/conf/autoload_configs/event_socket.conf.xml" ]]; then
    esl_conf="${NX_FS_INSTALL_PREFIX}/conf/autoload_configs/event_socket.conf.xml"
  else
    nx_warn "FreeSWITCH ESL config not found — skipping ESL configuration"
    return 0
  fi

  fs_dir="${fs_dir:-${esl_conf%/autoload_configs/event_socket.conf.xml}}"
  local esl_password
  esl_password="$(openssl rand -hex 24)"

  # Restrict to localhost and set generated password
  sed -i "s|<param name=\"listen-ip\" value=\"[^\"]*\"/>|<param name=\"listen-ip\" value=\"127.0.0.1\"/>|" \
    "$esl_conf" 2>/dev/null || true
  sed -i "s|<param name=\"password\" value=\"[^\"]*\"/>|<param name=\"password\" value=\"${esl_password}\"/>|" \
    "$esl_conf" 2>/dev/null || true
  chgrp freeswitch "$esl_conf"
  chmod 0640 "$esl_conf"

  # Write a root-only secrets file that app.sh reads into .env
  local secrets_dir='/etc/nexvary'
  mkdir -p "$secrets_dir"
  chmod 700 "$secrets_dir"

  local secrets_file="${secrets_dir}/freeswitch.conf"
  cat > "$secrets_file" <<EOF
# NEXVARY CX Cloud — FreeSWITCH configuration
# Generated by installer on $(date -Iseconds)
FREESWITCH_HOST=127.0.0.1
FREESWITCH_CONF_DIR=${fs_dir}
FREESWITCH_MANAGE_TENANT_XML=${manage_tenants}
FREESWITCH_ESL_PORT=${NX_FS_ESL_PORT}
FREESWITCH_ESL_PASSWORD=${esl_password}
EOF
  chmod 640 "$secrets_file"
  chown root:www-data "$secrets_file" 2>/dev/null || chown root:nginx "$secrets_file" 2>/dev/null || true

  nx_ok "FreeSWITCH ESL configured on 127.0.0.1:${NX_FS_ESL_PORT}"

  # Reload FreeSWITCH to apply the new ESL password on a reinstall.
  # On a fresh install FreeSWITCH is not yet started at this point, so the
  # check is a no-op.
  if nx_freeswitch_running; then
    nx_info "Restarting FreeSWITCH to apply ESL configuration change…"
    systemctl restart freeswitch
    sleep 3
  fi
}

# ── Health check ──────────────────────────────────────────────────────────────

nx_freeswitch_running() {
  systemctl is-active --quiet freeswitch 2>/dev/null
}

# Use a private profile for probes. Do not expose the ESL secret in process arguments.
nx_fs_probe() (
  local profile
  if [[ -n "$_esl_pass" ]]; then
    umask 077
    profile=$(mktemp -d) || exit 1
    trap 'rm -f -- "$profile/.fs_cli_conf"; rmdir -- "$profile"' EXIT
    printf '[default]\nhost => 127.0.0.1\nport => %s\npassword => %s\n' \
      "$NX_FS_ESL_PORT" "$_esl_pass" > "$profile/.fs_cli_conf" || exit 1
    export HOME="$profile"
  fi
  fs_cli -x "$1"
)

nx_verify_freeswitch() {
  if [[ "${NX_FS_SKIP:-}" == '1' ]]; then
    nx_warn "FreeSWITCH verification skipped (NX_FS_SKIP=1)"
    return 0
  fi

  nx_step "Verifying FreeSWITCH"

  if ! nx_freeswitch_running; then
    nx_error "FreeSWITCH service is not running."
    systemctl status freeswitch --no-pager 2>/dev/null || true
    local log_path
    log_path="${NX_FS_INSTALL_PREFIX}/log/freeswitch.log"
    [[ -f '/var/log/freeswitch/freeswitch.log' ]] && log_path='/var/log/freeswitch/freeswitch.log'
    nx_fatal "FreeSWITCH did not start. Check ${log_path}"
  fi

  nx_ok "FreeSWITCH service is active"

  # Wait for the ESL port to become bound — fatal if it does not open.
  local esl_port="${NX_FS_ESL_PORT}"
  local esl_wait=0 esl_start_timeout=90 listeners
  while :; do
    if listeners=$(ss -H -ltn "sport = :${esl_port}" 2>/dev/null) && [[ -n "$listeners" ]]; then
      break
    fi
    if ! nx_freeswitch_running; then
      nx_fatal 'FreeSWITCH stopped before ESL became ready. Check: journalctl -xe -u freeswitch'
    fi
    if (( esl_wait >= esl_start_timeout )); then
      nx_fatal "FreeSWITCH ESL port ${esl_port} did not open within ${esl_start_timeout} seconds. Check: journalctl -xe -u freeswitch"
    fi
    sleep 1
    esl_wait=$((esl_wait + 1))
  done
  nx_ok "FreeSWITCH ESL is listening on 127.0.0.1:${esl_port} (after ${esl_wait}s)"

  if ! command -v fs_cli &>/dev/null; then
    if [[ -n "${NX_FRESH_DIR:-}" ]]; then
      nx_fatal 'fs_cli is required to authenticate ESL and verify native FreeSWITCH modules.'
    fi
    nx_warn "fs_cli not found — skipping authenticated ESL and module checks"
    return 0
  fi

  # Read the ESL password that nx_configure_freeswitch_esl stored.
  local _esl_pass=''
  if [[ -f /etc/nexvary/freeswitch.conf ]]; then
    _esl_pass="$(grep '^FREESWITCH_ESL_PASSWORD=' /etc/nexvary/freeswitch.conf 2>/dev/null | cut -d'=' -f2- | tr -d '[:space:]' || echo '')"
  fi

  # Test authenticated ESL connection — fail closed.
  local _esl_status
  _esl_status="$(nx_fs_probe 'show status' 2>/dev/null || echo '')"
  if echo "$_esl_status" | grep -q 'UP'; then
    nx_ok "FreeSWITCH ESL authenticated connection verified"
  else
    nx_fatal "FreeSWITCH ESL authentication failed. ESL is listening but fs_cli cannot connect. Check FREESWITCH_ESL_PASSWORD in /etc/nexvary/freeswitch.conf"
  fi

  # Module checks with the same authenticated session.
  # 'unknown' is not acceptable here: ESL is proven to work, so the only
  # valid responses are 'true' (loaded) or 'false' (not loaded).
  local sofia_ok esl_ok
  sofia_ok="$(nx_fs_probe 'module_exists mod_sofia' 2>/dev/null || echo 'FAIL')"
  esl_ok="$(nx_fs_probe 'module_exists mod_event_socket' 2>/dev/null || echo 'FAIL')"
  if [[ -n "${NX_FRESH_DIR:-}" ]]; then
    [[ "$(nx_fs_probe 'module_exists mod_spandsp' 2>/dev/null)" == true ]] ||
      nx_fatal 'FreeSWITCH fax module mod_spandsp is not loaded.'
    nx_ok 'mod_spandsp is loaded'
  fi
  if [[ "$sofia_ok" == *'true'* ]]; then
    nx_ok "mod_sofia is loaded"
  else
    nx_fatal "mod_sofia is not loaded (got: ${sofia_ok}). FreeSWITCH SIP stack unavailable. Check: journalctl -xe -u freeswitch"
  fi
  if [[ "$esl_ok" == *'true'* ]]; then
    nx_ok "mod_event_socket is loaded"
  else
    nx_fatal "mod_event_socket is not loaded (got: ${esl_ok}). ESL integration unavailable. Check: journalctl -xe -u freeswitch"
  fi
}

# Activate CDR on the managed, credential-free source installation. The module
# writes delivery failures to the protected spool when Laravel is unavailable.
nx_prepare_native_cdr() (
  umask 077
  local private_config=/etc/nexvary/freeswitch.conf
  local conf_dir="${NX_FS_INSTALL_PREFIX}/conf/autoload_configs"
  [[ -f "$private_config" && -f "${NX_FS_INSTALL_PREFIX}/mod/mod_xml_cdr.so" ]] || return 0
  # shellcheck source=/dev/null
  source "$private_config"
  [[ "${FREESWITCH_MANAGE_TENANT_XML:-}" == true &&
     "${FREESWITCH_CONF_DIR:-}" == "${NX_FS_INSTALL_PREFIX}/conf" ]] || return 0

  local staged password_file spool_dir target modules response options=()
  # The root-only build TMPDIR is not traversable by the application user.
  staged=$(mktemp -d /var/tmp/nexvary-cdr.XXXXXX)
  trap 'rm -rf -- "$staged"' EXIT
  chown "$NX_APP_USER:$NX_APP_USER" "$staged"
  spool_dir="${NX_FS_INSTALL_PREFIX}/log/cdr-failed"
  install -d -o freeswitch -g freeswitch -m 0700 "$spool_dir"
  target="$conf_dir/xml_cdr.conf.xml"
  modules="$conf_dir/modules.conf.xml"
  [[ ! -L "$conf_dir" && ! -L "$target" && ! -L "$modules" ]] ||
    nx_fatal "Managed CDR configuration must not use symbolic links."

  case "${NX_HTTPS:-}" in
    self|selfsigned) options+=(--ca-file="/etc/ssl/nexvary/${NX_DOMAIN}/fullchain.pem") ;;
  esac
  nx_ensure_cdr_secret
  runuser -u "$NX_APP_USER" -- env TMPDIR="$staged" FREESWITCH_CONF_DIR="$staged" APP_CONFIG_CACHE="$staged/config.php" \
    php "${NX_APP_DIR}/artisan" nexvary:pbx:write-cdr-config --error-directory="$spool_dir" "${options[@]}" \
    >/dev/null 2>&1 || nx_fatal "Could not generate protected FreeSWITCH CDR configuration."

  # Point fs_cli at a mode-0600 profile so the password stays out of arguments.
  password_file=$(mktemp -d "$conf_dir/.nexvary-cdr.XXXXXX")
  trap 'rm -rf -- "$staged" "$password_file"' EXIT
  printf '[default]\nhost => 127.0.0.1\nport => %s\npassword => %s\n' \
    "$NX_FS_ESL_PORT" "$FREESWITCH_ESL_PASSWORD" > "$password_file/.fs_cli_conf"
  local cli=(env "HOME=$password_file" fs_cli)
  local loaded
  loaded=$("${cli[@]}" -x 'module_exists mod_xml_cdr')
  [[ "$loaded" == true || "$loaded" == false ]] ||
    nx_fatal "FreeSWITCH did not report the CDR module state."
  if cmp -s "$staged/autoload_configs/xml_cdr.conf.xml" "$target" &&
      [[ "$loaded" == true ]] && grep -Eq '^[[:space:]]*<load module="mod_xml_cdr"/>' "$modules"; then
    nx_ok "Authenticated HTTPS CDR delivery is configured"
    return 0
  fi

  if [[ "$loaded" == true ]] && ! grep -Fq 'NEXVARY managed CDR delivery' "$target"; then
    nx_fatal "An unmanaged FreeSWITCH CDR destination is already active."
  fi
  cp -p "$target" "$password_file/previous-cdr.xml"
  cp -p "$modules" "$password_file/previous-modules.xml"
  local new_config
  new_config=$(mktemp "$conf_dir/.cdr-config.XXXXXX")
  install -o root -g freeswitch -m 0640 "$staged/autoload_configs/xml_cdr.conf.xml" "$new_config"
  mv -fT "$new_config" "$target"
  sed -i -E 's|<!--[[:space:]]*<load module="mod_xml_cdr"/>[[:space:]]*-->|<load module="mod_xml_cdr"/>|' "$modules"
  local action=load
  [[ "$loaded" != true ]] || action=reload
  response=$("${cli[@]}" -x 'reloadxml') || response=''
  if [[ "$response" == +OK* ]]; then
    response=$("${cli[@]}" -x "$action mod_xml_cdr") || response=''
  fi
  if ! grep -Eq '^[[:space:]]*<load module="mod_xml_cdr"/>' "$modules" ||
      [[ "$response" != +OK* || "$response" == *-ERR* ]] ||
      [[ "$("${cli[@]}" -x 'module_exists mod_xml_cdr')" != true ]]; then
    mv -f "$password_file/previous-cdr.xml" "$target"
    mv -f "$password_file/previous-modules.xml" "$modules"
    "${cli[@]}" -x 'reloadxml' >/dev/null 2>&1 || true
    if [[ "$loaded" == true ]]; then
      "${cli[@]}" -x 'reload mod_xml_cdr' >/dev/null 2>&1 || true
    elif [[ "$("${cli[@]}" -x 'module_exists mod_xml_cdr')" == true ]]; then
      "${cli[@]}" -x 'unload mod_xml_cdr' >/dev/null 2>&1 || true
    fi
    nx_fatal "FreeSWITCH did not activate authenticated HTTPS CDR delivery."
  fi
  nx_ok "Authenticated HTTPS CDR delivery is configured"
)
