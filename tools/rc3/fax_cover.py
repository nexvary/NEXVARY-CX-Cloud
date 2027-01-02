"""Prepend a bilingual cover to flattened fax pages for the existing PDF uploader.

Run offline with Pillow (RAQM enabled) and DejaVu Sans. Input is a local
multipage one-bit TIFF, 1728 x 1145, 204 x 98 dpi. Supply metadata on stdin
as JSON containing sender and destination so it stays out of process lists.
"""
import argparse
import json
import os
from pathlib import Path
import re
import sys
import unicodedata

from PIL import Image, ImageDraw, ImageFont, ImageSequence, features

SIZE = (1728, 1145)


def render(sender, destination, total):
    if not features.check_feature('raqm'):
        raise RuntimeError('Arabic shaping requires RAQM')
    if not 2 <= total <= 50:
        raise ValueError('Page count outside the fax limit')
    sheet = Image.new('L', (1728, 2290), 255)
    pen = ImageDraw.Draw(sheet)

    def line(x, y, text, size, width, bold=False, rtl=False):
        name = 'DejaVuSans-Bold.ttf' if bold else 'DejaVuSans.ttf'
        font = ImageFont.truetype(name, size)
        opts = dict(font=font, direction='rtl' if rtl else 'ltr', anchor='ra' if rtl else 'la')
        left, top, right, bottom = pen.textbbox((x, y), text, **opts)
        if right-left > width or left < 70 or right > 1658 or bottom > 2220 or top < 70:
            raise ValueError('Label does not fit, shorten the display name')
        pen.text((x, y), text, fill=0, **opts)

    line(116, 104, 'NEXVARY', 76, 760, True)
    line(1612, 112, 'ورقة غلاف الفاكس', 62, 820, True, True)
    pen.rectangle((116, 234, 1612, 247), fill=0)
    line(116, 320, 'Fax transmission', 108, 1496, True)
    for index, (en, ar, value) in enumerate([
        ('From', 'المرسل', sender), ('To', 'الوجهة', destination),
        ('Pages including cover', 'عدد الصفحات مع الغلاف', str(total)),
    ]):
        if not isinstance(value, str) or not value.strip() or len(value) > 80 or any(
            unicodedata.category(ch).startswith('C') or not re.fullmatch(r'[ -~\u0621-\u063a\u0641-\u0652\u0660-\u0669]', ch)
            for ch in value
        ):
            raise ValueError('Unsupported or empty fax metadata')
        y = 606 + index * 398
        pen.line((116, y, 1612, y), fill=0, width=4)
        line(116, y+53, en, 48, 720, True)
        line(1612, y+53, ar, 50, 740, True, True)
        rtl = any(unicodedata.bidirectional(ch) == 'AL' for ch in value)
        line(1612 if rtl else 116, y+165, value.strip(), 75, 1470, rtl=rtl)
    pen.line((116, 1800, 1612, 1800), fill=0, width=6)
    line(1612, 1900, 'للمستلم المقصود فقط', 53, 1470, rtl=True)
    line(116, 2010, 'For the intended recipient only', 46, 1400)
    return sheet.resize(SIZE, Image.Resampling.LANCZOS).point(lambda x: 255 if x > 160 else 0, '1')


def prepare(source, target, sender, destination):
    pages = []
    with Image.open(source, formats=['TIFF']) as doc:
        for page in ImageSequence.Iterator(doc):
            if page.mode != '1' or page.size != SIZE or len(pages) >= 49:
                raise ValueError('Unsupported page or too many pages')
            pages.append(page.copy())
    front = render(sender, destination, len(pages)+1)
    with target.open('xb') as stream:
        try:
            os.fchmod(stream.fileno(), 0o600)
            front.save(stream, format='PDF', save_all=True, append_images=pages, dpi=(204, 98))
            if stream.tell() > 4*1024*1024:
                raise ValueError('PDF exceeds the fax uploader limit')
        except BaseException:
            target.unlink()
            raise
    return front


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('source', type=Path)
    parser.add_argument('output', type=Path)
    args = parser.parse_args()
    values = json.loads(sys.stdin.buffer.read(4096))
    prepare(args.source, args.output, values['sender'], values['destination'])
