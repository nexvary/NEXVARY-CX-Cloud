"""TLS termination for the disposable FreeSWITCH admission and CDR callbacks."""

import os
import re
import ssl
import sys
import tempfile
import time
from http.client import HTTPConnection
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Lock


control = Path(sys.argv[6])
control_lock = Lock()


class CallbackProxy(BaseHTTPRequestHandler):
    def do_POST(self):
        paths = ('/webhooks/freeswitch/cdr', '/webhooks/freeswitch/outbound-admission')
        path = self.path.partition('?')[0]
        if path not in paths:
            self.send_error(404)
            return
        length = int(self.headers.get('Content-Length', '0'))
        if not 0 < length <= 1024 * 1024:
            self.send_error(413)
            return
        data = self.rfile.read(length)
        replay = False
        if path == '/webhooks/freeswitch/cdr':
            capture_dir = os.environ.get('QA_CDR_CAPTURE_DIR')
            uuid = re.search(rb'<uuid>\s*([0-9a-fA-F-]{36})\s*</uuid>', data)
            if capture_dir and uuid:
                target = Path(capture_dir) / f'{uuid.group(1).decode("ascii")}.cdr.xml'
                with tempfile.NamedTemporaryFile(dir=capture_dir, prefix='.cdr-', delete=False) as captured:
                    captured.write(data)
                    captured_path = Path(captured.name)
                os.chmod(captured_path, 0o600)
                os.replace(captured_path, target)
                marker = target.with_suffix('.delay')
                if marker.exists():
                    # Only the explicitly selected lab UUID is delayed.
                    time.sleep(2)
                    marker.with_suffix('.delivered').touch()
                if target.with_suffix('.defer').exists():
                    (control / 'suppliers-deferred').touch()
                    # Keep the exact body for authenticated redelivery in the
                    # chosen order. Never acknowledge a pending CDR as posted.
                    self.send_error(503)
                    return
            with control_lock:
                target = control / 'interrupted-uuid'
                if target.is_file() and b'<uuid>' + target.read_bytes() + b'</uuid>' in data:
                    if not (control / 'interruption-observed').exists():
                        (control / 'interruption-observed').touch()
                        self.send_error(503)
                        return
                    replay = not (control / 'retry-and-replay-observed').exists()
        headers = {key: self.headers[key] for key in ('Content-Type', 'Authorization') if key in self.headers}
        connection = HTTPConnection(sys.argv[1], int(sys.argv[2]), timeout=4)
        try:
            connection.request('POST', self.path, data, headers)
            result = connection.getresponse()
            body = result.read()
            if replay and result.status == 200:
                connection.request('POST', self.path, data, headers)
                duplicate = connection.getresponse()
                duplicate.read()
                if duplicate.status != 200:
                    self.send_error(502)
                    return
                (control / 'retry-and-replay-observed').touch()
            self.send_response(result.status)
            self.send_header('Content-Type', result.headers.get('Content-Type', 'text/plain'))
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)
        finally:
            connection.close()

    def log_message(self, *_args):
        pass


server = ThreadingHTTPServer(('127.0.0.1', int(sys.argv[3])), CallbackProxy)
tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
tls.load_cert_chain(sys.argv[4], sys.argv[5])
server.socket = tls.wrap_socket(server.socket, server_side=True)
server.serve_forever()
