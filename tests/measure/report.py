#!/usr/bin/env python3
"""Prints the table of a measurement and its findings; exit 1 with a finding.

report.py ANSWERS.tsv MEASURED.jsonl MAX_ROWS MAX_QUERIES [KEPT.tsv [full]]

ANSWERS has a line for every request sent (number, HTTP status, name, who asked), MEASURED a line of JSON for every request
the probe saw. A finding is: a request the probe did not see, an answer of 500 or more, a route without a sample
(status 000), more rows read than MAX_ROWS, more queries than MAX_QUERIES, and a member or an administrator who is
sent to the sign-in (301, 302, 401): the session was lost, and the page was not measured. Another refusal (400, 403,
404) is no finding: what somebody may not read is measured too, since a refusal should be cheap. So a request whose
sample is not there (404) still counts as measured; the list has no expected status for each request.

KEPT names the requests that may read more rows than MAX_ROWS, on the owner's word: a line for each with the name
of the request, its own limit of rows, and the reason. Such a request is a finding again when it reads more than
its own limit, and the exception itself is one when the request is back under MAX_ROWS, when it has no reason or
no limit above MAX_ROWS, when it stands twice, and, in a run of every request (`full`), when no request has its
name: an exception lives only as long as it is needed.
"""
import json
import sys


def read_kept(path: str, max_rows: int, findings: list) -> dict:
    """Reads the exceptions: name, own limit of rows, reason."""
    kept = {}
    with open(path, encoding='utf-8') as handle:
        for line in handle:
            line = line.rstrip('\n')
            if not line.strip() or line.startswith('#'):
                continue
            parts = line.split('\t')
            name = parts[0]
            limit = int(parts[1]) if len(parts) > 1 and parts[1].isdigit() else 0
            reason = parts[2].strip() if len(parts) > 2 else ''
            if name in kept:
                findings.append(f'{name}: kept twice')
            elif limit <= max_rows:
                findings.append(f'{name}: kept without a limit of its own above {max_rows}')
            elif not reason:
                findings.append(f'{name}: kept without a reason')
            else:
                kept[name] = limit
    return kept


def main() -> int:
    answers_path, measured_path, max_rows, max_queries = sys.argv[1], sys.argv[2], int(sys.argv[3]), int(sys.argv[4])
    findings = []
    kept = read_kept(sys.argv[5], max_rows, findings) if len(sys.argv) > 5 else {}
    full = len(sys.argv) > 6 and sys.argv[6] == 'full'
    used = set()
    measured = {}
    with open(measured_path, encoding='utf-8') as handle:
        for line in handle:
            line = line.strip()
            if line.startswith('{'):
                row = json.loads(line)
                measured[row['name']] = row

    rows = []
    with open(answers_path, encoding='utf-8') as handle:
        for line in handle:
            if not line.strip():
                continue
            parts = line.rstrip('\n').split('\t')
            number, status, name = parts[:3]
            who = parts[3] if len(parts) > 3 else 'guest'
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
            elif who != 'guest' and status in ('301', '302', '401'):
                findings.append(f'{name}: HTTP {status} for a request of {who}: the session was lost, so the page was not measured')
            limit = kept.get(name, max_rows)
            if name in kept:
                used.add(name)
                if seen['rows'] <= max_rows:
                    findings.append(f"{name}: kept with a limit of {limit} rows, but it reads {seen['rows']}, within the limit {max_rows} of every request")
            if seen['rows'] > limit:
                slowest = seen['slowest'][0] if seen['slowest'] else [0, '']
                findings.append(f"{name}: {seen['rows']} rows read, limit {limit}; slowest {slowest[0]} ms: {slowest[1][:200]}")
            if seen['queries'] > max_queries:
                findings.append(f"{name}: {seen['queries']} queries, limit {max_queries}")

    if full:
        for name in kept:
            if name not in used:
                findings.append(f'{name}: kept, but no request has this name')

    print(f"{'request':<52} {'HTTP':>4} {'queries':>7} {'rows':>9} {'scanned':>9} {'seconds':>7}")
    for name, status, seen in rows:
        print(f"{name[:52]:<52} {status:>4} {seen['queries']:>7} {seen['rows']:>9} {seen['scanned']:>9} {seen['seconds']:>7.3f}")
    print(f'{len(rows)} requests measured, {len(used)} of them kept over the limit, findings: {len(findings)}')
    for finding in findings:
        print(f'  FINDING {finding}')
    return 1 if findings or not rows else 0


if __name__ == '__main__':
    sys.exit(main())
