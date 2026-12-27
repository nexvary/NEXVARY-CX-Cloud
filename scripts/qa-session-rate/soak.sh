uptime_s() { cut -d. -f1 /proc/uptime; }
for hours in 8 24; do
 start=$(uptime_s)
 end=$((start + hours*3600))
 count=0
 echo "begin $hours hours $(date -u)"
 while test "$(uptime_s)" -lt "$end"; do
    kill -0 "$fs" "$mock"
    check_esl
    /lab/usr/bin/sipp -sf uas.xml -i 127.0.0.1 -p 5090 -mi 127.0.0.1 -mp 9100 -m 1 -timeout 20 -nostdin >uas 2>&1 &
    server=$!
    sleep 1
    /lab/usr/bin/sipp 127.0.0.1:5080 -sf uac.xml -s +201000000000 -i 127.0.0.1 -p 5062 -mi 127.0.0.1 -mp 8100 -m 1 -d 2000 -timeout 14 -nostdin >uac 2>&1
    wait "$server"
    for f in uac uas; do grep -Eq 'Successful call.*[|] +1 *$' "$f"; done
    count=$((count+1))
    echo "elapsed=$(($(uptime_s)-start)) completed=$count rss_kb=$(awk '/VmRSS/{print $2}' /proc/$fs/status)"
    sleep 24
 done
  check_esl
 echo "PASS $hours hours $count cycles $(date -u)"
done
