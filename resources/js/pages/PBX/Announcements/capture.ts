// Produce the same mono PCM format accepted by AnnouncementMedia.
export function wave(samples: Float32Array, from: number, to: number) {
  if (!Number.isInteger(from) || !Number.isInteger(to) || from < 0 || to > samples.length ||
      to <= from || to - from > 16000 * 120) throw Error('Invalid recording range');
  const size = 2 * (to - from);
  const buffer = new ArrayBuffer(44 + size);
  const view = new DataView(buffer);
  const tag = (at: number, text: string) => new Uint8Array(buffer, at, 4).set(new TextEncoder().encode(text));
  tag(0, 'RIFF');
  view.setUint32(4, 36 + size, true);
  tag(8, 'WAVE');
  tag(12, 'fmt ');
  view.setUint32(16, 16, true);
  view.setUint16(20, 1, true);
  view.setUint16(22, 1, true);
  view.setUint32(24, 16000, true);
  view.setUint32(28, 32000, true);
  view.setUint16(32, 2, true);
  view.setUint16(34, 16, true);
  tag(36, 'data');
  view.setUint32(40, size, true);
  for (let i = from; i < to; i++) {
    view.setInt16(44 + 2 * (i - from), Math.round(Math.max(-1, Math.min(1, samples[i])) * 32767), true);
  }
  return new File([buffer], 'greeting.wav', {type:'audio/wav'});
}

export async function capture(signal: AbortSignal, started: (stop: () => void) => void) {
  const stream = await navigator.mediaDevices.getUserMedia({audio: {channelCount: 1}, video: false});
  const chunks: Blob[] = [];
  let timer = 0;
  try {
    signal.throwIfAborted();
    await new Promise<void>((resolve, reject) => {
      const recorder = new MediaRecorder(stream);
      const stop = () => { if (recorder.state === 'recording') recorder.stop(); };
      signal.addEventListener('abort', stop, {once: true});
      recorder.ondataavailable = e => chunks.push(e.data);
      recorder.onerror = reject;
      recorder.onstop = () => resolve();
      recorder.start();
      timer = window.setTimeout(stop, 119000);
      started(stop);
    });
  } finally {
    clearTimeout(timer);
    stream.getTracks().forEach(track => track.stop());
  }
  signal.throwIfAborted();
  const ctx = new OfflineAudioContext(1, 1, 16000);
  const audio = await ctx.decodeAudioData(await new Blob(chunks).arrayBuffer());
  if (audio.duration > 120) throw Error('Too long');
  return audio.getChannelData(0);
}
