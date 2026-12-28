from pathlib import Path
root=Path('scripts/voicemail-lab')
p=root/'switch.sh'
p.write_text(p.read_text().replace('# Allow one', '''sed -i -E 's/(name="max-(record|msg)-len" value=")[0-9]+/\\18/g' autoload_configs/voicemail.conf.xml
# Allow one'''))
p=root/'test.sh'
p.write_text(p.read_text().replace('grep "1 passed"', 'cat /tmp/duration; grep "1 passed"').replace('echo "Voicemail integration', 'if test -f /tmp/duration; then cat /tmp/duration; fi; echo "Voicemail integration'))
p=root/'NativeVoicemailTest.php'
p.write_text(p.read_text().replace('    $tone->setInput', '''    $meter = new Process(['python3','-c','import sys,wave; w=wave.open(sys.argv[1]); print(w.getnframes()/w.getframerate())',$path]);
    $length = (float) $meter->mustRun()->getOutput();
    file_put_contents('/tmp/duration', sprintf("V12 measured %.3f s\\n", $length));
    expect($length)->toBeBetween(7.8,8.25);
    $tone->setInput'''))
p=root/'run.sh'
p.write_text(p.read_text().replace('docker exec -i "$web" bash', '''sleep 3
docker exec "$switch" grep -E 'name="(max|min)-[a-z-]+".*value="[0-9]+"' "$root/fs/autoload_configs/voicemail.conf.xml" || true
docker exec -i "$web" bash'''))
