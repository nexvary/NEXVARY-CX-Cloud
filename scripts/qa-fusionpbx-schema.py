#!/usr/bin/env python3
"""Compare a read-only PostgreSQL inventory with pinned FusionPBX source."""

import argparse
import json
from pathlib import Path
import re
import subprocess


TABLES = {
    'v_gateways': 'app/gateways/app_config.php',
    'v_destinations': 'app/destinations/app_config.php',
    'v_dialplans': 'app/dialplans/app_config.php',
    'v_dialplan_details': 'app/dialplans/app_config.php',
    'v_domains': 'core/domains/app_config.php',
}
TABLE = re.compile(r"""\['table'\]\['name'\]\s*=\s*["'](\w+)["'];""")
COLUMN = re.compile(r"""\['fields'\]\[\$\w+\]\['name'\](?:\['text'\])?\s*=\s*["'](\w+)["'];""")
PG_TYPE = re.compile(r"""\['type'\]\['pgsql'\]\s*=\s*["']([^"']+)""")
DEFAULT_TYPE = re.compile(r"""\['type'\]\s*=\s*["']([^"']+)""")
DEPRECATED = re.compile(r"""\['deprecated'\]\s*=\s*["']true["'];""")
INVENTORY_ENTRY = re.compile(r'^\s*(v_[a-z_]+)\s*\|\s*([a-z_][a-z_0-9]*)\s*\|\s*([a-z][a-z ]+)\s*$')
VERSION = re.compile(r"""\breturn\s+["']([0-9]+\.[0-9]+\.[0-9]+)["']\s*;""")


def normalize_type(value):
    return 'timestamp with time zone' if value == 'timestamptz' else value


def inventory(path):
    observed = {table: {} for table in TABLES}
    for line in path.read_text(encoding='utf-8').splitlines():
        match = INVENTORY_ENTRY.fullmatch(line)
        if match is None or match[1] not in observed:
            continue
        table, name, field_type = match.groups()
        if name in observed[table]:
            raise ValueError(f'Duplicate inventory column {table}.{name}.')
        observed[table][name] = normalize_type(field_type.strip())
    empty = [table for table, fields in observed.items() if not fields]
    if empty:
        raise ValueError('Missing inventory tables: ' + ', '.join(empty))
    return observed


def official_fields(source, table):
    tables = list(TABLE.finditer(source))
    starts = [index for index, match in enumerate(tables) if match[1] == table]
    if len(starts) != 1:
        raise ValueError(f'Expected one declaration of {table} in FusionPBX.')
    start = starts[0]
    end = tables[start + 1].start() if start + 1 < len(tables) else len(source)
    block = source[tables[start].end():end]
    fields = list(COLUMN.finditer(block))
    official = {}
    for index, match in enumerate(fields):
        next_column = fields[index + 1].start() if index + 1 < len(fields) else len(block)
        metadata = block[match.end():next_column]
        if DEPRECATED.search(metadata):
            continue
        field_type = PG_TYPE.search(metadata) or DEFAULT_TYPE.search(metadata)
        if field_type is None or match[1] in official:
            raise ValueError(f'Ambiguous definition of {table}.{match[1]} in FusionPBX.')
        official[match[1]] = normalize_type(field_type[1])
    if not official:
        raise ValueError(f'No FusionPBX column definitions found for {table}.')
    return official


def git(repo, *args):
    return subprocess.run(
        ['git', '--no-replace-objects', '-C', str(repo), *args],
        check=True, text=True, capture_output=True, timeout=15,
    ).stdout.strip()


def compare(repo, ref, observed):
    commit = git(repo, 'rev-parse', '--verify', '--end-of-options', f'{ref}^{{commit}}')
    version_source = git(repo, 'show', f'{commit}:core/software/resources/classes/software.php')
    version = VERSION.search(version_source)
    sources = {file: git(repo, 'show', f'{commit}:{file}') for file in set(TABLES.values())}
    report = {'ref': ref, 'commit': commit, 'declared_version': version[1] if version else None, 'tables': {}}
    for table, columns in observed.items():
        expected = official_fields(sources[TABLES[table]], table)
        report['tables'][table] = {
            'observed_count': len(columns),
            'official_count': len(expected),
            'absent_from_inventory': sorted(expected.keys() - columns.keys()),
            'absent_from_source': sorted(columns.keys() - expected.keys()),
            'type_mismatches': {
                name: {'observed': columns[name], 'official': expected[name]}
                for name in sorted(columns.keys() & expected.keys()) if columns[name] != expected[name]
            },
        }
    report['matches'] = all(
        not (table['absent_from_inventory'] or table['absent_from_source'] or table['type_mismatches'])
        for table in report['tables'].values()
    )
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--repo', required=True, type=Path)
    parser.add_argument('--inventory', required=True, type=Path)
    parser.add_argument('refs', nargs='+')
    args = parser.parse_args()
    try:
        observed = inventory(args.inventory)
        reports = [compare(args.repo, ref, observed) for ref in args.refs]
    except (OSError, ValueError, subprocess.SubprocessError) as error:
        parser.exit(2, f'Could not compare the FusionPBX schema: {error}\n')
    print(json.dumps(reports, indent=2))
    return 0 if any(report['matches'] for report in reports) else 1


if __name__ == '__main__':
    raise SystemExit(main())
