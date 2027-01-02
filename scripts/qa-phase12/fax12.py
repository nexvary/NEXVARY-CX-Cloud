"""Two isolated SpanDSP T.30 endpoints over G.711 mu-law, without a carrier.
Requires libspandsp.so.2, Python 3.11/12 and Pillow.
"""
import audioop
import ctypes as c
import hashlib
from pathlib import Path
import tempfile

from PIL import Image, ImageDraw, ImageSequence

lib = c.CDLL("libspandsp.so.2")
ptr, integer = c.c_void_p, c.c_int
callback = c.CFUNCTYPE(None, ptr, ptr, integer)


def bind(name, result, *args):
    function = getattr(lib, name)
    function.restype = result
    function.argtypes = args
    return function


init = bind("fax_init", ptr, ptr, integer)
free = bind("fax_free", integer, ptr)
state = bind("fax_get_t30_state", ptr, ptr)
idle = bind("fax_set_transmit_on_idle", None, ptr, integer)
send = bind("t30_set_tx_file", None, ptr, c.c_char_p, integer, integer)
receive = bind("t30_set_rx_file", None, ptr, c.c_char_p, integer)
watch = bind("t30_set_phase_e_handler", None, ptr, callback, ptr)
tx = bind("fax_tx", integer, ptr, ptr, integer)
rx = bind("fax_rx", integer, ptr, ptr, integer)


def pages(count=2):
    result = []
    for number in range(1, count + 1):
        page = Image.new("1", (1728, 1145), 1)
        draw = ImageDraw.Draw(page)
        draw.text((60, 60), f"Synthetic test page {number}", fill=0)
        for i in range(1, 16):
            draw.rectangle((60, 100 + 60*i, 60 + 40*i*(1+(number-1)%2), 115 + 60*i), fill=0)
        result.append(page)
    return result


def fingerprint(page):
    return page.size, hashlib.sha256(page.convert("1").tobytes()).hexdigest()


def run(directory, reverse, page_count=2, document=None):
    source, target = directory / "tx.tif", directory / "rx.tif"
    originals = document if document is not None else pages(page_count)[::(-1 if reverse else 1)]
    originals[0].save(source, save_all=True, append_images=originals[1:], compression="group3", dpi=(204, 98))
    endpoints = [init(None, int(i == reverse)) for i in range(2)]
    completed = {}

    @callback
    def finish(_, side, code):
        completed[side] = code

    try:
        for i, endpoint in enumerate(endpoints):
            if not endpoint:
                raise RuntimeError("Could not initialize endpoint")
            idle(endpoint, 1)
            watch(state(endpoint), finish, i+1)
        send(state(endpoints[reverse]), bytes(source), -1, -1)
        receive(state(endpoints[1-reverse]), bytes(target), -1)
        for tick in range(9000 + 2000 * max(0, page_count - 2)):
            for i in range(2):
                frame = (c.c_int16 * 160)()
                count = tx(endpoints[i], frame, 160)
                if count < 0 or count > 160:
                    raise RuntimeError("Invalid sample count")
                payload = audioop.lin2ulaw(bytes(frame), 2)
                samples = audioop.ulaw2lin(payload, 2)
                rx(endpoints[1-i], (c.c_int16 * 160).from_buffer_copy(samples), 160)
            if len(completed) == 2:
                break
    finally:
        for endpoint in endpoints:
            if endpoint:
                free(endpoint)
    if completed != {1: 0, 2: 0}:
        raise RuntimeError(f"T.30 termination {completed}")
    with Image.open(target) as image:
        result = [fingerprint(page) for page in ImageSequence.Iterator(image)]
    if result != list(map(fingerprint, originals)):
        raise RuntimeError(f"Page mismatch {result} vs {list(map(fingerprint, originals))}")
    print(f"PASS {reverse}->{1-reverse} phase E {completed}, {(tick+1)*0.02:.2f}s media, pages {result}")


if __name__ == "__main__":
    for direction in (0, 1):
        with tempfile.TemporaryDirectory() as tmp:
            run(Path(tmp), direction)
