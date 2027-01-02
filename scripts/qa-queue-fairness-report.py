#!/usr/bin/env python3
"""Verify isolated mod_callcenter receipts without printing call IDs or raw records."""

import collections
import pathlib
import sys


def rows(path):
    return [line.split('\t') for line in path.read_text().splitlines() if line != 'READY']


def require(condition, message):
    if not condition:
        sys.exit(message)


def report(root):
    agents = {}
    for tenant in ('a', 'b'):
        agents[tenant] = {identity: number for number, identity in
                          (line.split() for line in (root / tenant).read_text().splitlines()) if number != 'QUEUE'}
    cases = rows(root / 'cases')
    receipts = rows(root / 'bridges')
    actual = dict(receipts)
    require(len(actual) == len(receipts), 'Duplicate bridge receipt for a queue member.')
    require(len({row[0] for row in cases}) == len(cases) == len({row[2] for row in cases}),
            'Queue member or test label reused across calls.')
    events = collections.defaultdict(list)
    for call, queue, action, agent, cause, micros in rows(root / 'events'):
        events[call].append((int(micros), queue, action, agent, cause))

    counts = collections.defaultdict(lambda: collections.Counter(offers=0, answers=0))
    waits = collections.defaultdict(list)
    offer_waits = collections.defaultdict(list)
    busy_waits = None
    rotations = []
    for label, tenant, call in cases:
        history = sorted(events[call])
        starts = [event for event in history if event[2] == 'member-queue-start']
        require(len(starts) == 1 and starts[0][0] > 0, f'{label}: expected one timed queue entry.')
        joined = starts[0][0]
        offers = [event for event in history if event[2] == 'agent-offering']
        answers = [event for event in history if event[2] == 'bridge-agent-start']
        for instant, queue, action, agent, _ in history:
            require(queue.endswith(f'@ci-tenant-{tenant}.pbx.test'), f'{label}: event escaped the tenant queue.')
            if action in ('agent-offering', 'bridge-agent-start', 'bridge-agent-fail'):
                require(agent in agents[tenant] and instant >= joined, f'{label}: foreign or untimed agent event.')
        if label not in actual:
            require(label in ('abandoned', 'interrupted') and not offers and not answers,
                    f'{label}: a waiting call was offered to an ineligible agent.')
            if label == 'abandoned':
                require(any(event[2] == 'member-queue-end' and event[4] == 'Cancel' for event in history),
                        'The abandoned caller has no cancellation receipt.')
            continue
        require(len(answers) == 1 and answers[0][3] == actual[label], f'{label}: SIP bridge and answer disagree.')
        require(any(offer[3] == actual[label] and offer[0] <= answers[0][0] for offer in offers),
                f'{label}: an answer was recorded without a preceding offer.')
        if label.startswith('fair-'):
            require(len(offers) == 1, f'{label}: unexpected offer during the comparable sample.')
            number = agents[tenant][actual[label]]
            rotations.append(number)
            counts[number]['offers'] += len(offers)
            counts[number]['answers'] += 1
            waits[number].append((answers[0][0] - joined) // 1000)
            offer_waits[number].append((offers[0][0] - joined) // 1000)
        elif label == 'rejected':
            failures = [event for event in history if event[2] == 'bridge-agent-fail']
            require(len(failures) == 1 and failures[0][4] == 'USER_BUSY'
                    and agents[tenant][failures[0][3]] == '1002' and len(offers) == 2,
                    'The first-choice busy offer did not fall back exactly once.')
            busy_waits = ((failures[0][0] - joined) // 1000, (answers[0][0] - failures[0][0]) // 1000)
            require(busy_waits[1] >= 0, 'The fallback answer preceded the busy rejection.')
        else:
            require(len(offers) == 1, f'{label}: made an offer to a busy or unavailable agent.')

    expected = {'fair-1-1', 'fair-1-2', 'fair-1-3', 'fair-2-1', 'fair-2-2', 'fair-2-3',
                'rejected', 'held', 'waiting', 'foreign', 'recovered', 'recovered-other', 'parallel-first', 'parallel-second'}
    require(set(actual) == expected and len(cases) == len(expected) + 2 and busy_waits is not None,
            'The reproducible queue call batch is incomplete.')
    require(actual['parallel-first'] != actual['parallel-second'], 'Simultaneous calls reached the same agent.')
    require(rotations[:3] == rotations[3:] and rotations[0] == '1002' and len(set(rotations)) == 3,
            'The comparable batches did not select by priority tie-break then oldest idle.')
    for number, label in [('1002', 'A1'), ('5296', 'A2'), ('5297', 'A3')]:
        print(f'{label}: {counts[number]["offers"]} offers, {counts[number]["answers"]} answers, '
              f'offer waits {offer_waits[number]} ms, answer waits {waits[number]} ms.')
    print(f'Busy rejection observed at {busy_waits[0]} ms, with one fallback answer after {busy_waits[1]} ms.')
    print(f'{len(expected)} completed SIP/RTP/CDR calls, one abandonment and one interrupted waiter. Both tenants recovered.')


if __name__ == '__main__':
    try:
        report(pathlib.Path(sys.argv[1]))
    except (KeyError, TypeError, ValueError):
        sys.exit('Invalid synthetic queue receipt.')
