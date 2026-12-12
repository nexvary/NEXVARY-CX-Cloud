export type AudioWindow = { stream: string; received: number; lost: number; sent: number; time: number };
export type Quality = { jitterMs?: number; rttMs?: number; loss?: number; stalled?: boolean };
const finite = (value: unknown): value is number => typeof value === 'number' && Number.isFinite(value);
const ms = (seconds: unknown) => finite(seconds) && seconds >= 0 ? Math.round(seconds * 1000) : undefined;

export function assessAudio(stats: RTCStatsReport, previous?: AudioWindow) {
  const rows = Array.from(stats.values());
  const audio = rows.filter(row => row.kind === 'audio' || row.mediaType === 'audio');
  const inbound = audio.filter(row => row.type === 'inbound-rtp');
  const outbound = audio.filter(row => row.type === 'outbound-rtp');
  const quality: Quality = {};
  if (inbound.length !== 1 || outbound.length !== 1) return { quality };
  const rx = inbound[0], tx = outbound[0];
  quality.jitterMs = ms(rx.jitter);
  const transport = stats.get(tx.transportId);
  const pair = transport?.selectedCandidatePairId && stats.get(transport.selectedCandidatePairId);
  if (pair?.state === 'succeeded') quality.rttMs = ms(pair.currentRoundTripTime);
  if (![rx.packetsReceived, rx.packetsLost, tx.packetsSent, rx.timestamp].every(finite)) return { quality };
  const current: AudioWindow = { stream: JSON.stringify([rx.ssrc, tx.ssrc]), received: rx.packetsReceived,
    lost: rx.packetsLost, sent: tx.packetsSent, time: rx.timestamp };
  if (previous?.stream === current.stream && current.time > previous.time) {
    const received = current.received - previous.received, lost = current.lost - previous.lost;
    const sent = current.sent - previous.sent;
    if (received >= 0 && lost >= 0 && received + lost > 0)
      quality.loss = Math.round(1000 * lost / (received + lost)) / 10;
    // A packet gap is evidence of missing RTP, not proof of silent audio.
    if (current.time - previous.time >= 4000 && current.time - previous.time <= 8000)
      quality.stalled = sent >= 50 && received === 0;
  }
  return { quality, current };
}
