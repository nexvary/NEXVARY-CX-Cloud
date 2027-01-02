import wave,numpy as np,sys
from pathlib import Path
tones=[440,660,880]*3+[int(r.split()[-1]) for r in open(str(Path(__file__).with_name('times5.txt')))]
files=sorted(Path('/tmp/tones5').glob('*.wav'))
assert len(files)==len(tones)==21
for i,p in enumerate(files):
 with wave.open(str(p)) as f:
  x=np.frombuffer(f.readframes(f.getnframes()),'<i2')
  hz=np.argmax(abs(np.fft.rfft(x)))*f.getframerate()/len(x)
  print(p.stem,len(x),round(hz,2),tones[i],'PASS' if abs(hz-tones[i])<=1 else 'FAIL')
  assert len(x)>=4000 and abs(hz-tones[i])<=1
