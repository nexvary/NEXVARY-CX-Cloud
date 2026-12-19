'use strict';

const fs = require('node:fs');
const http = require('node:http');
const https = require('node:https');

function createBridgeServer(tlsOptions, registration) {
  const handler = (request, response) => {
    if (request.method === 'GET' && request.url === '/health') {
      response.writeHead(200, { 'Content-Type': 'application/json' });
      response.end(JSON.stringify({ status: 'ok', service: 'nexvary-rtc-bridge', calling: 'disabled' }));
      return;
    }

    const path = request.url.split('?', 1)[0];
    const legacyEndpoint = path === '/ice-config' || path === '/ws';
    response.writeHead(legacyEndpoint ? 503 : 404, { 'Cache-Control': 'no-store' });
    response.end();
  };

  const server = tlsOptions ? https.createServer(tlsOptions, handler) : http.createServer(handler);
  server.on('upgrade', (request, socket, head) => {
    if (request.url === '/register' && registration) {
      registration.upgrade(request, socket, head);
      return;
    }
    socket.end('HTTP/1.1 503 Service Unavailable\r\nConnection: close\r\nContent-Length: 0\r\n\r\n');
  });

  return server;
}

if (require.main === module) {
  const cert = process.env.RTC_TLS_CERT ?? '/etc/nexvary-cx/rtc/cert.pem';
  const key = process.env.RTC_TLS_KEY ?? '/etc/nexvary-cx/rtc/key.pem';
  const tls = process.env.RTC_TLS === 'true' && fs.existsSync(cert)
    ? { cert: fs.readFileSync(cert), key: fs.readFileSync(key) }
    : undefined;
  const browserMode = process.env.RTC_BROWSER_REGISTRATION;
  const registration = ['true', 'outbound', 'calling'].includes(browserMode)
    ? require('./registration').createRegistration({
      key: process.env.RTC_REGISTRATION_SIGNING_KEY,
      origin: process.env.RTC_BROWSER_ORIGIN,
      upstream: process.env.RTC_SIP_UPSTREAM_WSS,
      allowCalls: ['outbound', 'calling'].includes(browserMode),
      allowIncoming: browserMode === 'calling',
      checkGrants: true,
      ca: process.env.RTC_SIP_UPSTREAM_CA ? fs.readFileSync(process.env.RTC_SIP_UPSTREAM_CA) : undefined,
    }) : undefined;
  const server = createBridgeServer(tls, registration);
  const port = Number(process.env.RTC_BRIDGE_PORT ?? '3000');
  const bindAddress = process.env.RTC_BIND_ADDRESS ?? '127.0.0.1';

  server.listen(port, bindAddress, () => {
    process.stdout.write('RTC service ready.\n');
  });

  for (const signal of ['SIGTERM', 'SIGINT']) {
    process.once(signal, () => {
      registration?.close();
      server.close();
      server.closeAllConnections();
    });
  }
}

module.exports = { createBridgeServer };
