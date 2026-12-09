'use strict';

const assert = require('node:assert/strict');
const http = require('node:http');
const { randomBytes } = require('node:crypto');
const { once } = require('node:events');
const { test } = require('node:test');
const { createBridgeServer } = require('../src/index.js');

test('reports healthy transport with browser calling disabled and exposes no ICE configuration', async (t) => {
  const server = createBridgeServer();
  t.after(() => { server.close(); server.closeAllConnections(); });
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');

  const base = `http://127.0.0.1:${server.address().port}`;
  const health = await fetch(`${base}/health`);
  assert.equal(health.status, 200);
  assert.deepEqual(await health.json(), {
    status: 'ok', service: 'nexvary-rtc-bridge', calling: 'disabled',
  });

  const ice = await fetch(`${base}/ice-config`);
  assert.equal(ice.status, 503);
  assert.equal(ice.headers.get('cache-control'), 'no-store');
  assert.equal(await ice.text(), '');
  assert.equal((await fetch(`${base}/unknown`)).status, 404);

  const request = http.get(`${base}/ws`, { headers: {
    Connection: 'Upgrade',
    Upgrade: 'websocket',
    'Sec-WebSocket-Version': '13',
    'Sec-WebSocket-Key': randomBytes(16).toString('base64'),
  } });
  const result = await Promise.race([
    once(request, 'response').then(([response]) => { response.resume(); return response.statusCode; }),
    once(request, 'upgrade').then(([, socket]) => { socket.destroy(); return 101; }),
  ]);
  assert.equal(result, 503);
});
