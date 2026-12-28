"""Compare both production paths to Python Decimal, without any database or network."""
from decimal import Decimal, ROUND_CEILING, ROUND_HALF_UP
from pathlib import Path
from random import Random
from subprocess import run
from tempfile import TemporaryDirectory

worker = r"""
require 'vendor/autoload.php';
$engine = new App\Services\Billing\RatingEngine(new App\Services\Billing\CurrencyService());
$price = new ReflectionMethod($engine, 'price');
$contracts = new App\Services\Billing\SupplierTariffs($argv[1], 'USD');
while ($row = fgetcsv(STDIN, 0, ',', '"', '')) {
    [$prefix,$minute,$fee,$min,$step,$duration] = $row;
    $quote = $price->invoke($engine, ['rate_per_minute'=>$minute,'connection_fee'=>$fee,
        'billing_increment'=>(int)$step,'minimum_duration'=>(int)$min], (int)$duration);
    echo $quote['amount'], ',', $contracts->expected(null, '+1'.$prefix, (int)$duration),
        ',', $contracts->expected(null, '+2'.$prefix, (int)$duration), PHP_EOL;
}
"""


def reference(duration, minimum, step, rate, fee, initial):
    if not duration:
        return '0.000000'
    base = minimum if initial else 0
    blocks = (Decimal(max(0, duration - base)) / step).to_integral_value(rounding=ROUND_CEILING)
    seconds = minimum if duration < minimum else base + blocks * step
    return str((Decimal(fee) + Decimal(rate) * seconds / 60).quantize(Decimal('0.000001'), ROUND_HALF_UP))


rng = Random(18)
cases, expected = [], []
with TemporaryDirectory() as folder:
    path = Path(folder) / 'contracts.csv'
    with path.open('w') as stream:
        stream.write('gateway,prefix,currency,per_minute,setup,minimum_seconds,increment_seconds,rounding_policy\n')
        for index in range(1000):
            prefix = f'{index:04}'
            minimum, step = rng.randrange(121), rng.choice([1, 6, 10, 15, 30, 60, 90])
            rate, fee = (format(Decimal(rng.randrange(n)) / 1000000, '.6f') for n in (10**12, 10**10))
            if not index:
                minimum, step, rate, fee = 30, 60, '0.60', '0'
            for digit, policy in enumerate(['elapsed', 'after_minimum'], 1):
                stream.write(f'unassigned,{digit}{prefix},USD,{rate},{fee},{minimum},{step},{policy}\n')
            for duration in [0, 1, minimum, minimum+1, step, step+1, 29, 30, 31, 59, 60, 61, 119, 120, 121, 5, 10, 300, 600, 1800, 3600] + [rng.randrange(86401) for _ in range(79)]:
                cases.append(f'{prefix},{rate},{fee},{minimum},{step},{duration}\n')
                retail, block = [reference(duration, minimum, step, rate, fee, p) for p in (False, True)]
                expected.append(f'{retail},{retail},{block}')
    result = run(['php', '-r', worker, str(path)], input=''.join(cases), text=True,
                 cwd=Path(__file__).resolve().parents[1], capture_output=True, check=True)
    rows = result.stdout.splitlines()
    if len(rows) != 100000:
        raise RuntimeError(len(rows))
    for i, (got, wanted) in enumerate(zip(rows, expected)):
        if got != wanted:
            raise ValueError((cases[i], got, wanted))
    print('100000 cases passed. 31s retail, elapsed, after_minimum:', rows[3])
