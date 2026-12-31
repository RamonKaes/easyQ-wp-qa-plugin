#!/usr/bin/env bash
# Measures what every page, REST list and admin screen of easyQ costs the database on a site with a large stock.
#
#   tests/measure/measure.sh [QUESTIONS]     start, fill, measure, remove (default 200000 questions)
#   KEEP=1 tests/measure/measure.sh          leave the instance running, for a second look
#   tests/measure/measure.sh again           measure the running instance once more, without filling
#   ONLY='^page category' tests/measure/measure.sh again     only the requests whose name matches
#   tests/measure/measure.sh end             remove the instance
#
# It runs in an instance of wp-env of its own (tests/measure/wp-env.json, port 8890): neither the development
# site nor the test site is touched. fill.php writes the stock, urls.php lists the requests from the plugin, the
# must-use plugin in mu-plugins/ records for each request the queries and the rows the database read for them.
# A request over a limit, an answer that is an error, and a route the list cannot fill are findings; a run with a
# finding ends with exit 1. The limits say what a page of a list may cost whatever the size of the site: they are
# set a little over what was measured on 2026-12-06 with 200,000 questions, and a page that reads the whole
# table is over them by orders of magnitude. A request that may read more on the owner's word stands in
# tests/measure/kept.tsv with a limit of its own and the reason: over that limit it is a finding again, and so is
# an exception that is no longer needed. Local only, about ten minutes; not part of the CI.
set -uo pipefail
cd "$(dirname "$0")/../.." || exit 1

CONFIG=tests/measure/wp-env.json
B=http://localhost:8890
L=${L:-${XDG_STATE_HOME:-$HOME/.local/state}/easyq-measure}
MAX_ROWS=${MAX_ROWS:-20000}
MAX_QUERIES=${MAX_QUERIES:-150}
KEPT=tests/measure/kept.tsv
umask 077
mkdir -p "$L"

wp() { npx wp-env run cli --config="$CONFIG" wp "$@" 2>/dev/null | tr -d '\r'; }

start() {
	local size=$1
	npx wp-env start --config="$CONFIG" > "$L/env.log" 2>&1 || { cat "$L/env.log"; exit 1; }
	npx wp-env clean development --config="$CONFIG" >> "$L/env.log" 2>&1
	wp plugin activate easyq > /dev/null
	wp eval-file wp-content/plugins/easyq/tests/measure/fill.php "$size" | tee "$L/fill.log"
	grep -q '^Success: Filled' "$L/fill.log" || { echo 'The fill failed.'; exit 1; }
}

# The measurement signs in like a browser. The passwords are made here and kept in the folder of the run only.
login() {
	local who=$1 user=$2 password
	password=$(head -c 24 /dev/urandom | base64 | tr -d '/+=')
	wp user update "$user" --user_pass="$password" --skip-email > /dev/null
	rm -f "$L/$who.cookies"
	curl -s -o /dev/null -c "$L/$who.cookies" -b 'wordpress_test_cookie=WP%20Cookie%20check' \
		--data-urlencode "log=$user" --data-urlencode "pwd=$password" --data-urlencode 'testcookie=1' "$B/wp-login.php"
	grep -q wordpress_logged_in "$L/$who.cookies" || { echo "Could not sign in as $who."; exit 1; }
}

measure() {
	local first who name url n=0 nonce scope=full
	first=$(sed -n 's/.*first member \([0-9]*\)\..*/\1/p' "$L/fill.log")
	[[ -n "$first" ]] || { echo 'No fill to measure.'; exit 1; }
	login admin admin
	login member "member1"
	: > "$L/guest.cookies"

	wp eval-file wp-content/plugins/easyq/tests/measure/urls.php "$first" > "$L/urls.tsv"
	# The admin screens of the plugin, from the menu as the administrator sees it.
	curl -s -b "$L/admin.cookies" "$B/wp-admin/admin.php?page=easyq" \
		| grep -o "admin.php?page=easyq[a-z-]*" | sort -u \
		| while read -r page; do printf 'admin\tadmin %s\t%s\n' "${page#admin.php?page=}" "$B/wp-admin/$page"; done >> "$L/urls.tsv"
	grep -q 'admin easyq-posts' "$L/urls.tsv" || { echo 'The menu of the plugin was not read.'; exit 1; }
	if [[ -n "${ONLY:-}" ]]; then
		awk -F'\t' -v only="$ONLY" '$2 ~ only' "$L/urls.tsv" > "$L/urls.only" && mv "$L/urls.only" "$L/urls.tsv"
	fi

	npx wp-env run cli --config="$CONFIG" rm -f wp-content/easyq-measure.jsonl > /dev/null 2>&1
	: > "$L/answers.tsv"
	while IFS=$'\t' read -r who name url; do
		n=$((n + 1))
		if [[ "$url" == UNKNOWN ]]; then
			printf '%s\t000\t%s\n' "$n" "$name" >> "$L/answers.tsv"
			continue
		fi
		nonce=()
		if [[ "$who" != guest && "$url" == *wp-json* ]]; then
			nonce=(-H "X-WP-Nonce: $(curl -s -b "$L/$who.cookies" "$B/wp-admin/admin-ajax.php?action=rest-nonce")")
		fi
		printf '%s\t%s\t%s\t%s\n' "$n" "$(curl -s -o /dev/null -w '%{http_code}' -b "$L/$who.cookies" -H "X-EasyQ-Measure: $n" "${nonce[@]}" "$url")" "$name" "$who" >> "$L/answers.tsv"
	done < "$L/urls.tsv"
	npx wp-env run cli --config="$CONFIG" cat wp-content/easyq-measure.jsonl 2>/dev/null > "$L/measured.jsonl"

	# The exceptions are checked against every request only when every request was measured.
	[[ -n "${ONLY:-}" ]] && scope=some
	python3 tests/measure/report.py "$L/answers.tsv" "$L/measured.jsonl" "$MAX_ROWS" "$MAX_QUERIES" "$KEPT" "$scope" | tee "$L/report.txt"
	return "${PIPESTATUS[0]}"
}

end() { npx wp-env destroy --config="$CONFIG" --force > /dev/null 2>&1; rm -f "$L"/*.cookies; }

case "${1:-}" in
	end) end ;;
	again) measure ;;
	*)
		start "${1:-200000}"
		measure
		result=$?
		[[ -n "${KEEP:-}" ]] || end
		exit "$result"
		;;
esac
