#!/usr/bin/env python3
"""Prints the table of a measurement and its findings; exit 1 with a finding.

report.py ANSWERS.tsv MEASURED.jsonl MAX_ROWS MAX_QUERIES

ANSWERS has a line for every request sent (number, HTTP status, name), MEASURED a line of JSON for every request
the probe saw. A finding is: a request the probe did not see, an answer of 500 or more, a route without a sample
(status 000), more rows read than MAX_ROWS, more queries than MAX_QUERIES. A refusal (401, 403, 404) is no finding:
what a guest may not read is measured too, since a refusal should be cheap.
"""
import json
import sys


def main() -> int:
    answers_path, measured_path, max_rows, max_queries = sys.argv[1], sys.argv[2], int(sys.argv[3]), int(sys.argv[4])
    measured = {}
    with open(measured_path, encoding='utf-8') as handle:
        for line in handle:
            line = line.strip()
            if line.startswith('{'):
                row = json.loads(line)
                measured[row['name']] = row

    findings = []
    rows = []
    with open(answers_path, encoding='utf-8') as handle:
        for line in handle:
            if not line.strip():
                continue
            number, status, name = line.rstrip('\n').split('\t', 2)
            seen = measured.get(number)
            if status == '000':
                findings.append(f'{name}: no sample for this route, it was not measured')
                continue
            if seen is None:
                findings.append(f'{name}: the probe did not see the request (HTTP {status})')
                continue
            rows.append((name, status, seen))
            if int(status) >= 500:
                findings.append(f'{name}: HTTP {status}')
            if seen['rows'] > max_rows:
                slowest = seen['slowest'][0] if seen['slowest'] else [0, '']
                findings.append(f"{name}: {seen['rows']} rows read, limit {max_rows}; slowest {slowest[0]} ms: {slowest[1][:200]}")
            if seen['queries'] > max_queries:
                findings.append(f"{name}: {seen['queries']} queries, limit {max_queries}")

    print(f"{'request':<52} {'HTTP':>4} {'queries':>7} {'rows':>9} {'scanned':>9} {'seconds':>7}")
    for name, status, seen in rows:
        print(f"{name[:52]:<52} {status:>4} {seen['queries']:>7} {seen['rows']:>9} {seen['scanned']:>9} {seen['seconds']:>7.3f}")
    print(f'{len(rows)} requests measured, findings: {len(findings)}')
    for finding in findings:
        print(f'  FINDING {finding}')
    return 1 if findings or not rows else 0


if __name__ == '__main__':
    sys.exit(main())
