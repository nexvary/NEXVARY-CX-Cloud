"""Run directly with Pillow, Ghostscript and libspandsp."""
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

from fax_cover import SIZE, prepare, render
from PIL import Image, ImageSequence

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'scripts/qa-phase12'))
import fax12
import t38test


class CoverTest(unittest.TestCase):
    def test_received(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            source, pdf, tif = (folder / name for name in ['in.tif', 'out.pdf', 'out.tif'])
            originals = fax12.pages(2)
            originals[0].save(source, save_all=True, append_images=originals[1:])
            args = source, pdf, 'مختبر الفاكس', 'Test desk B'
            front = prepare(*args)
            self.assertEqual(front.tobytes(), render(*args[2:], 3).tobytes())
            self.assertEqual(pdf.stat().st_mode & 0o777, 0o600)
            self.assertRaises(FileExistsError, prepare, *args)
            subprocess.run(['gs', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dQUIET',
                            '-dFIXEDMEDIA', '-dPDFFitPage', '-sPAPERSIZE=letter',
                            '-dAdjustWidth=1', '-dLastPage=51', '-r204x196', '-sDEVICE=tiffg3',
                            f'-sOutputFile={tif}', '-f', pdf], check=True)
            with Image.open(tif) as frames:
                doc = [p.resize(SIZE) for p in ImageSequence.Iterator(frames)]
            self.assertEqual(len(doc), 3)
            fax12.run(folder, False, page_count=3, document=doc)
            t38test.run(folder, True, page_count=3, document=doc)

    def test_invalid(self):
        for name in ['W'*78, 'x\n', 'A\u202eB', '']:
            self.assertRaises(ValueError, render, name, 'Desk', 2)
        self.assertRaises(ValueError, render, 'A', 'B', 51)


if __name__ == '__main__':
    unittest.main()
