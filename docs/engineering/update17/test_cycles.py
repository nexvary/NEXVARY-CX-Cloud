import unittest

from lab.summarize import parse, summarize


def example():
    lines = ['Synthetic outbound lab on ' + 'f' * 40]
    for i in range(1, 301):
        mode = int(i % 3 == 2)
        lines += [
            f'Reviewing attempt {i}',
            f'ack attempt={i} uuid=00000000-0000-4000-8000-{i:012d} private={mode} ms={i}',
            f'privacy={mode} RTP increase (incoming/outgoing): endpoint 1 12/12, endpoint 2 14/14',
            'Disposition, billable seconds, debit: NORMAL_CLEARING|4|0.040000',
            f'Verifying lab headers for attempt {i}',
            f'INVITE=1 PAI=1 Privacy={mode}',
            f'PASS attempt={i} channels=0 holds=0 duplicate=0 privacy_mismatch=0',
        ]
    return '\n'.join(lines + ['PASS cycles=100'])


class Cycles(unittest.TestCase):
    def test_complete(self):
        self.assertEqual(summarize(parse(example())), 'calls=300 ack_ms p50=150 p95=285 max=300 total_usd=12.000000')

    def test_rejects_incomplete_or_inconsistent_evidence(self):
        for key, replacement in [('holds=0', 'holds=1'), ('PASS cycles=100', ''), ('12/12', '0/12'),
                                 ('Privacy=1', 'Privacy=0'), ('0.040000', '0.080000'),
                                 ('-000000000002', '-000000000001'), ('duplicate=0', 'duplicate=1')]:
            with self.subTest(key=key), self.assertRaises(ValueError):
                parse(example().replace(key, replacement, 1))


if __name__ == '__main__':
    unittest.main()
