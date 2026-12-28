from pathlib import Path
import sys
cap=int(sys.argv[1])
if cap not in (8,11,14):
    raise ValueError("lab durations only")
root=Path('scripts/voicemail-lab')
p=root/'switch.sh'
p.write_text(p.read_text().replace('# Allow one', '''sed -i -E 's/(name="max-(record|msg)-len" value=")[0-9]+/\\1@SECONDS@/g' autoload_configs/voicemail.conf.xml
# Allow one'''.replace('@SECONDS@',str(cap-1))))
p=root/'test.sh'
p.write_text(p.read_text().replace('grep "1 passed"', 'cat /tmp/duration; grep "1 passed"').replace('echo "Voicemail integration', 'if test -f /tmp/duration; then cat /tmp/duration; fi; echo "Voicemail integration'))
p=root/'NativeVoicemailTest.php'
p.write_text(p.read_text().replace('    $tone->setInput', '''    $meter = new Process(['python3','-c','import sys,wave; w=wave.open(sys.argv[1]); print(w.getnframes()/w.getframerate())',$path]);
    $length = (float) $meter->mustRun()->getOutput();
    file_put_contents('/tmp/duration', sprintf("V12 measured %.3f s\\n", $length));
    expect($length)->toBeBetween(@MIN@,@MAX@);
    $tone->setInput'''.replace('@MIN@',str(cap-1.05)).replace('@MAX@',str(cap))))
p=root/'run.sh'
p.write_text(p.read_text().replace('docker exec -i "$web" bash', '''sleep 3
docker exec "$switch" grep -E 'name="(max|min)-[a-z-]+".*value="[0-9]+"' "$root/fs/autoload_configs/voicemail.conf.xml" || true
docker exec -i "$web" bash'''))

# Include the greeting and enough actual RTP after it for each long deposit.
p=root/'test.sh'
p.write_text(p.read_text().replace('range(8000 * 20)','range(8000 * 28)'))
