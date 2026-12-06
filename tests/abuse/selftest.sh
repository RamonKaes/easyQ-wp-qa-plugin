#!/usr/bin/env bash
# Self-test of the checks of the abuse catalogue: before a green run counts, the tool has to show it can be red.
# selftest.sh wrong|right|broken-off|empty|no-expectation|no-value|twice: exit 1, 0, 1, 1, 1, 1, 1.
# Runs without a site; `Abuse_Catalogue_Test` runs it in the unit suite.
set -uo pipefail
A=$(cd "$(dirname "$0")" && pwd)
source "$A/check.sh"
L=$(mktemp -d); LOG=$L/log; : > "$L/findings.txt"; : > "$L/checks.txt"
trap 'rm -rf "$L"' EXIT
case "${1:-}" in
	wrong) check S1 "a visitor sends the form" "200" "403"; check S2 "status" "403" "4[0-9]{2}"; finish 2 ;;
	right) check S1 "a visitor sends the form" "403" "403"; check S2 "status" "403" "4[0-9]{2}"; finish 2 ;;
	broken-off) check S1 "a visitor sends the form" "403" "403"; finish 2 ;;
	# An expectation from a variable that came back empty, against an answer that is empty too.
	empty) check S1 "the vote stays" "" ""; check S2 "status" "403" "4[0-9]{2}"; finish 2 ;;
	no-expectation) check S1 "the vote stays" "7" ""; finish 1 ;;
	no-value) check S1 "status" "" "403|"; finish 1 ;;
	twice) check S1 "status" "403" "403"; check S1 "status" "403" "403"; finish 2 ;;
	*) echo "Usage: $0 wrong|right|broken-off|empty|no-expectation|no-value|twice" >&2; exit 64 ;;
esac
