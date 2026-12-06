# The checking half of the abuse catalogue. Sourced by lib.sh and by selftest.sh; needs $L (folder of the run) and $LOG.
#
# Every expectation of the catalogue is a `check`: a deviation is a finding, and a run with a finding ends with exit 1.
# An observation without an expectation is a `note`, what a section is about is a `claim`.

finding() { printf '  FINDING %s\n' "$*" | tee -a "$LOG"; echo "$*" >> "$L/findings.txt"; }

# check ID WHAT ACTUAL EXPECTED
# EXPECTED is an extended regular expression for the whole value ("4[0-9]{2}", "[1-9][0-9]*", "200|201").
# An empty EXPECTED or an empty ACTUAL is a finding, never a pass: an expectation taken from a variable that came back
# empty would match an answer that is empty too, and claim nothing. What is meant to be nothing is asked as a count.
check() {
	local id=$1 what=$2 actual=$3 expected=$4
	echo "$id" >> "$L/checks.txt"
	if [[ -z "$expected" || -z "$actual" ]]; then
		finding "$id $what: empty (is '$actual', expected '$expected'); a check without a value claims nothing"
	elif [[ "$actual" =~ ^($expected)$ ]]; then
		printf '  CHECK   %s %s: %s\n' "$id" "$what" "$actual" | tee -a "$LOG"
	else
		finding "$id $what: is '$actual', expected '$expected'"
	fi
}

# finish EXPECTED_CHECKS
# The end of a run: exit 1 with a finding, also when fewer or more checks ran than the script holds (a section that
# broke off), or when an ID was used twice.
finish() {
	local ran findings twice
	ran=$(wc -l < "$L/checks.txt")
	twice=$(sort "$L/checks.txt" | uniq -d | paste -sd' ')
	[[ -z "$twice" ]] || finding "checked twice: $twice"
	(( ran == $1 )) || finding "$ran of $1 checks ran"
	findings=$(wc -l < "$L/findings.txt")
	printf '%s checks: %s, findings: %s\n' "$(date +%H:%M:%S)" "$ran" "$findings" | tee -a "$LOG"
	(( findings == 0 ))
}
