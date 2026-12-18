#!/usr/bin/env bash
# Keep the media deadline. Diagnose early termination without printing SIP headers.
await_bridge() {
    local port=$1 caller_process=$2 peer_process=$3 limit=${4:-35}
    local reason=deadline attempt trace
    for ((attempt=0; attempt<=limit; attempt++)); do
        if [[ -f "$test_dir/denied-$port" ]]; then reason=denied; break; fi
        if ! kill -0 "$caller_process" 2>/dev/null; then reason=caller-exit; break; fi
        if ! kill -0 "$peer_process" 2>/dev/null; then reason=peer-exit; break; fi
        if [[ -f "$test_dir/answered-$port" ]]; then reason=answered; break; fi
        if ((attempt < limit)); then sleep .2; fi
    done
    printf '%s call=nexvary-admission-%s-%s@fixture.test state=%s poll=%d\n' "$EPOCHREALTIME" "$run" "$port" "$reason" "$attempt"
    for trace in "$test_dir/caller-$port.messages" "$test_dir/peer-5610.messages"; do
        [[ -f "$trace" ]] || continue
        awk '/^(INVITE|ACK|BYE|CANCEL) / {print $1}
             /^SIP\/2.0 [1-6][0-9][0-9] / {print $2}' "$trace" | tail -20 | sed "s/^/${trace##*\/} /"
    done
    [[ $reason == answered ]]
}
