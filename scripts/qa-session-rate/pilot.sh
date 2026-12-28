# Sourced by run.sh after ESL is responsive in the network-none container.
uptime_s() { cut -d. -f1 /proc/uptime; }
batch() {
    n=$1
    kill -0 "$fs" "$mock"
    check_esl
    before=$(awk '{print $14+$15}' /proc/$fs/stat)
    mark=$(cut -d" " -f1 /proc/uptime)
    sipp -sf uas.xml -i 127.0.0.1 -p 5090 -mi 127.0.0.1 -mp 9100 -m "$n" -timeout 30 -nostdin >uas 2>&1 &
    server=$!
    sleep 1
    sipp 127.0.0.1:5080 -sf uac.xml -s +201000000000 -i 127.0.0.1 -p 5062 -mi 127.0.0.1 -mp 8100 -m "$n" -l "$n" -r 10 -d 7500 -timeout 25 -nostdin >uac 2>&1
    wait "$server"
    for f in uac uas; do
        grep -Eq "Successful call.*[|] +$n *$" "$f"
        grep -Eq 'Failed call.*[|] +0 *$' "$f"
    done
    if [ "$n" -gt 1 ]; then grep -q "Peak was $n calls," uac; fi
    total=$((total+n))
    test "$(grep -c '^admitted$' mock.log)" = "$total"
    test "$(grep -c '^denied$' mock.log || true)" = 0
    check_esl
    rss=$(awk '/VmRSS/{print $2}' /proc/$fs/status)
    test "$rss" -gt 0
    after=$(awk '{print $14+$15}' /proc/$fs/stat)
    stop=$(cut -d" " -f1 /proc/uptime)
    # Debian Linux exposes /proc CPU times in USER_HZ (100 on x86-64).
    cpu=$(awk -v ticks="$((after-before))" -v begin="$mark" -v endmark="$stop" 'BEGIN {if (endmark<=begin) exit 1; printf "%.2f",ticks/(endmark-begin)}')
    echo "utc=$(date -u +%FT%TZ) elapsed=$(($(uptime_s)-start)) calls=$n total=$total fs_rss_kib=$rss fs_cpu_batch_pct=$cpu"
}
total=0
start=$(uptime_s)
batch 1
echo 'Smoke complete. Starting SIP-only pilot.'
start=$(uptime_s)
while [ "$(($(uptime_s)-start))" -le 900 ]; do
    for level in 1 5 10 20 30 60; do
        batch "$level"
    done
done
if grep -Eq 'Throttle Error|Over Session Rate' switch.log; then exit 1; fi
echo "SIP_ONLY elapsed=$(($(uptime_s)-start)) completed=$((total-1))"
