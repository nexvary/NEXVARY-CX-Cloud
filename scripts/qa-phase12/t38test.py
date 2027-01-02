"""Two T.38 terminals exchange IFP packets in memory. Requires fax12.py."""
from collections import deque
import ctypes as c
from pathlib import Path
import tempfile

from PIL import Image, ImageSequence
from fax12 import bind, callback, fingerprint, integer, pages, ptr, receive, send, watch

packet = c.CFUNCTYPE(integer, ptr, ptr, ptr, integer, integer)
create = bind('t38_terminal_init', ptr, ptr, integer, packet, ptr)
destroy = bind('t38_terminal_free', integer, ptr)
state = bind('t38_terminal_get_t30_state', ptr, ptr)
core = bind('t38_terminal_get_t38_core_state', ptr, ptr)
step = bind('t38_terminal_send_timeout', integer, ptr, integer)
accept = bind('t38_core_rx_ifp_packet', integer, ptr, ptr, integer, integer)


def run(directory, caller, disconnected=False, page_count=2, document=None):
    original = document if document is not None else pages(page_count)[::(-1 if caller else 1)]
    source, target = directory / 'send.tif', directory / 'receive.tif'
    original[0].save(source, save_all=True, append_images=original[1:], compression='group3', dpi=(204, 98))
    queue, sequence, completed = deque(), [0, 0], {}

    @packet
    def put(_, endpoint, buf, size, repeat):
        sender = endpoint - 1
        queue.append((1-sender, c.string_at(buf, size), sequence[sender]))
        sequence[sender] += 1
        return 0

    @callback
    def finish(_, endpoint, code):
        completed[endpoint] = code

    terminals = [create(None, int(i == caller), put, i + 1) for i in range(2)]
    try:
        for side, terminal in enumerate(terminals):
            if not terminal:
                raise RuntimeError("terminal init failed")
            watch(state(terminal), finish, side+1)
        send(state(terminals[caller]), bytes(source), -1, -1)
        receive(state(terminals[1-caller]), bytes(target), -1)
        for tick in range(9000 + 2000 * max(0, page_count - 2)):
            for terminal in terminals:
                step(terminal, 160)
            while queue:
                side, data, index = queue.popleft()
                if disconnected and tick > 320:
                    continue
                if accept(core(terminals[side]), data, len(data), index) < 0:
                    raise RuntimeError('IFP decode failed')
            if len(completed) == 2:
                break
    finally:
        for terminal in terminals:
            if terminal:
                destroy(terminal)
    if disconnected:
        if not completed.get(caller + 1):
            raise RuntimeError(f'Missing failure on disconnection {completed}')
    else:
        if completed != {1: 0, 2: 0}:
            raise RuntimeError(f'T.30 error {completed}')
        with Image.open(target) as decoded:
            if [fingerprint(page) for page in ImageSequence.Iterator(decoded)] != list(map(fingerprint, original)):
                raise RuntimeError('Mismatch after T.38 transmission')
    print(f'PASS T.38 caller={caller} disconnected={disconnected} IFP={sequence} phase E={completed}')


if __name__ == '__main__':
    for direction, interrupted in [(0, False), (1, False), (0, True)]:
        with tempfile.TemporaryDirectory() as tmp:
            run(Path(tmp), direction, interrupted)
