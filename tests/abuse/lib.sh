# Helpers of the abuse catalogue. Sourced by abuse.sh and setup.sh.
#
# The catalogue runs against the development site of wp-env (port 8888), never against another site: setup.sh saves
# its database, makes it new for the run and puts it back at the end.

A=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
P=$(cd "$A/../.." && pwd)
# The folder of a run holds the saved database of the site and the application passwords of the accounts of the run:
# outside of what a web server serves, and for the user alone.
: "${L:=${XDG_STATE_HOME:-$HOME/.local/state}/easyq-abuse}"
B=http://localhost:8888
API=$B/index.php?rest_route=/easyq/v1
LOG=$L/abuse.log
BODY=$L/body.json
HELPER=wp-content/plugins/easyq/tests/abuse/helper.php
mkdir -p -m 700 "$L"
source "$A/check.sh"

log() { printf '%s %s\n' "$(date +%H:%M:%S)" "$*" | tee -a "$LOG"; }
section() { printf '\n===== %s\n' "$*" | tee -a "$LOG"; }
# What a section is about, in words, with the place in Question2Answer 1.8.8 it follows; every expectation is a `check`.
claim() { printf '  CLAIM   %s\n' "$*" | tee -a "$LOG"; }
# An observation without an expectation.
note() { printf '  NOTE    %s\n' "$*" | tee -a "$LOG"; }

# wp ARGUMENTS: WP-CLI in the development site.
wp() { (cd "$P" && npx wp-env run cli wp "$@" 2>/dev/null); }
# helper COMMAND [ARGUMENTS]: tests/abuse/helper.php in the site; its last line.
helper() { wp eval-file "$HELPER" "$@" | tail -n 1; }
sql() { helper sql "$1"; }

# req WHO METHOD PATH [JSON]: a request to the REST API of easyQ as an account of accounts.txt, or as `visitor`.
# Prints the status; the body is in $BODY.
req() {
	local who=$1 method=$2 path=$3 json=${4:-} auth=()
	if [[ "$who" != visitor ]]; then
		auth=(-u "$(awk -v w="$who" '$1 == w { print $3 ":" $4 }' "$L/accounts.txt")")
		[[ ${auth[1]} != : && -n ${auth[1]} ]] || { echo "no-account-$who"; return; }
	fi
	# The address the request comes from: the web server of wp-env takes it from this header for requests of its
	# own network (mod_remoteip of the WordPress image), so the catalogue can come from several addresses.
	auth+=(-H "X-Forwarded-For: ${FROM:-203.0.113.1}")
	if [[ -n "$json" ]]; then
		curl -s -o "${OUT:-$BODY}" -w '%{http_code}' -X "$method" "${auth[@]}" -H 'Content-Type: application/json' --data "$json" "$API$path"
	else
		curl -s -o "${OUT:-$BODY}" -w '%{http_code}' -X "$method" "${auth[@]}" "$API$path"
	fi
}
# at_once COMMAND...: runs the lines read from standard input at the same moment, each a call of `req`; prints the
# statuses sorted, on one line.
at_once() {
	local line pids=() n=0
	while IFS= read -r line; do
		n=$(( n + 1 ))
		( OUT=/dev/null; echo "$(eval "$line")" > "$L/at-once-$n" ) &
		pids+=($!)
	done
	wait "${pids[@]}"
	cat "$L"/at-once-* | tr ' ' '\n' | sort | paste -sd' '
	rm -f "$L"/at-once-*
}
# count STATUS LIST: how often a status is in a list of statuses.
count() { tr ' ' '\n' <<< "$2" | grep -c "^$1\$" || true; }
# words N: a word that no other number gives, for texts the duplicate check takes as different.
WORDS=(amber birch cedar dune ember fjord grove heath isle jade kelp loam marsh nook opal pine quay reef sage tarn umber vale wren yarrow zinc alder brook cliff delta elm fern glen holt iris juniper knoll larch moor nettle oak)
word() { echo "${WORDS[$(( $1 % ${#WORDS[@]} ))]}$(( $1 / ${#WORDS[@]} ))"; }
# flood WHO FIRST LAST: questions with the numbers FIRST to LAST, one after the other; prints the statuses.
flood() {
	local i w out=()
	for (( i = $2; i <= $3; i++ )); do
		w=$(word "$i")
		out+=("$(req "$1" POST /questions "$(printf '{"title":"The %s of %s asks about %s today","content":"%s %s %s."}' "$w" "$w" "$w" "$w" "$w" "$w")")")
	done
	echo "${out[*]}"
}
# points WHO: the stored points of an account.
points() { sql "SELECT COALESCE((SELECT points FROM {p}userpoints WHERE user_id = $(id_of "$1")), 0)"; }
# state: what the tools of easyQ count again, as one value: the points of the users and the counters of the posts.
state() { helper state; }
# recounted: runs the tools and says whether they changed what was stored.
recounted() {
	local before after
	before=$(state)
	wp eval-file "$HELPER" state rows > "$L/state-before.txt"
	wp easyq recalc --all > /dev/null
	after=$(state)
	if [[ -n "$before" && "$before" == "$after" ]]; then
		echo same
	else
		# The rows that differ, into the log: the points of a user (first column the user) or the counters of a post
		# (id, type, upvotes, downvotes, net votes, flags, answers, selected answer, category).
		wp eval-file "$HELPER" state rows | diff "$L/state-before.txt" - >> "$LOG"
		echo changed
	fi
}
# errors: the errors PHP and the database logged since the run began (LOG_FROM, set by abuse.sh).
errors() { helper log "$LOG_FROM"; }
# field NAME: a field of the last answer, dots for depth ("votes.up"); `MISSING` if it is not there.
field() {
	python3 -c 'import json,sys
try:
    v=json.load(open(sys.argv[1]))
    for k in sys.argv[2].split("."):
        v=v[int(k)] if isinstance(v,list) else v[k]
    print(json.dumps(v) if isinstance(v,(dict,list)) else ("true" if v is True else "false" if v is False else "null" if v is None else v))
except Exception:
    print("MISSING")' "$BODY" "$1"
}
# id_of WHO: the user ID of an account.
id_of() { awk -v w="$1" '$1 == w { print $2 }' "$L/accounts.txt"; }
# ask WHO TITLE: a question; prints its ID, or a finding and 0.
ask() {
	local status
	status=$(req "$1" POST /questions "$(printf '{"title":"%s","content":"%s, asked for the abuse catalogue."}' "$2" "$2")")
	[[ "$status" == 201 ]] && field id || { finding "question refused ($2): $status $(field code)"; echo 0; }
}
# answer WHO QUESTION TEXT: an answer; prints its ID, or a finding and 0.
answer() {
	local status
	status=$(req "$1" POST "/questions/$2/answers" "$(printf '{"content":"%s"}' "$3")")
	[[ "$status" == 201 ]] && field id || { finding "answer refused ($3): $status $(field code)"; echo 0; }
}
# forward N hour|day: every stored time that far back, as if that much time had passed.
forward() {
	local seconds
	case $2 in day) seconds=$(( $1 * 86400 )) ;; hour) seconds=$(( $1 * 3600 )) ;; *) return 1 ;; esac
	helper shift "$seconds" > /dev/null
	OFFSET=$(( ${OFFSET:-0} + seconds ))
	log "TIME: $1 $2 forward (in total $(( OFFSET / 86400 )) days $(( OFFSET % 86400 / 3600 )) hours)"
}
