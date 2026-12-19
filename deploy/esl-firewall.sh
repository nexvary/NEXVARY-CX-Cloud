#!/usr/bin/env bash
# Render the dedicated host input table for the resolved Compose bridge.
set -euo pipefail

if [[ $# != 1 || ${1:-} == lo || ! ${1:-} =~ ^[[:alnum:]_][[:alnum:]_.-]{0,14}$ ]]; then
  printf 'Usage: %s <Docker bridge interface>\n' "${0##*/}" >&2
  exit 2
fi

cat <<RULES
add table inet nexvary_esl
delete table inet nexvary_esl
add table inet nexvary_esl
add chain inet nexvary_esl input { type filter hook input priority -25; policy accept; }
add rule inet nexvary_esl input iifname "lo" tcp dport 8021 accept
add rule inet nexvary_esl input iifname "$1" meta nfproto ipv4 tcp dport 8021 accept
add rule inet nexvary_esl input tcp dport 8021 counter drop
RULES
