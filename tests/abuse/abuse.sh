#!/usr/bin/env bash
# Abuse catalogue of easyQ: the patterns a Q&A site meets, sent over HTTP against a running site, with accounts of
# several levels, from several addresses, at the same moment and over a simulated year.
#
# Runs against the development site of wp-env (port 8888) only. It saves the database of that site, makes the site new,
# runs, and puts the database back (setup.sh). Logs in the folder of the run, ~/.local/state/easyq-abuse/ unless L names
# another, findings in findings.txt there.
# Every expectation is a `check` (check.sh): a deviation is a finding, and the run ends with exit 1.
# The expectations follow Question2Answer 1.8.8, named by file under qa-include/, and the settings as easyQ ships them.
#
# Usage: tests/abuse/abuse.sh            (about ten minutes)
#        KEEP=1 tests/abuse/abuse.sh     leaves the site of the run in place; `tests/abuse/setup.sh end` puts the saved one back
set -uo pipefail
source "$(dirname "$0")/lib.sh"
: > "$LOG"; : > "$L/findings.txt"; : > "$L/checks.txt"; OFFSET=0

"$A/setup.sh" start || { echo "The site could not be made new." >&2; exit 9; }
[[ -n "${KEEP:-}" ]] || trap '"$A/setup.sh" end' EXIT
LOG_FROM=$(helper log)
log "Abuse catalogue begins. HEAD $(git -C "$P" rev-parse --short HEAD), $(helper tables)"
check S0 "the site answers" "$(curl -s -o /dev/null -w '%{http_code}' "$B/")" 200

# ---------------------------------------------------------------------------------------------------------------------
section "A. Spam: the same text again"
claim "A text that was just posted is refused, whoever sends it (pages/ask.php:160, pages/question-submit.php:387 and 472)."
Q_SPAM='{"title":"How do I keep spam away from a forum","content":"Every day the same text arrives twenty times."}'
check A1 "a question" "$(req u1 POST /questions "$Q_SPAM")" 201
QA=$(field id)
check A2 "the same question again" "$(req u1 POST /questions "$Q_SPAM") $(field code)" "409 easyq_duplicate"
check A3 "the same question from another account and address" "$(FROM=203.0.113.2 req u2 POST /questions "$Q_SPAM") $(field code)" "409 easyq_duplicate"
AA=$(answer u2 "$QA" "Close the registration and moderate the first post of each account.")
check A4 "the same answer again" "$(req u2 POST "/questions/$QA/answers" '{"content":"Close the registration and moderate the first post of each account."}') $(field code)" "409 easyq_duplicate"
check A5 "six identical questions at the same moment: one is stored" "$(for i in 1 2 3 4 5 6; do echo "req u3 POST /questions '{\"title\":\"Six identical questions sent at the same moment\",\"content\":\"Sent six times at once.\"}'"; done | at_once)" "201 409 409 409 409 409"
check A6 "a visitor without the nonce of a form" "$(req visitor POST /questions '{"title":"A visitor asks without a form","content":"Sent from another site."}') $(field code)" "401 rest_question_login_required"

# ---------------------------------------------------------------------------------------------------------------------
section "B. Flood: more than an hour allows"
claim "An account and an address each have a number of questions per hour; the lower one decides (app/limits.php, qa_limits_remaining). easyQ ships 10 per account, 20 per address."
LIMIT_USER=$(wp eval 'echo \EasyQ\Settings\Options::get_int( "spam", "max_rate_user_qs" );' | tail -n 1)
LIMIT_IP=$(wp eval 'echo \EasyQ\Settings\Options::get_int( "spam", "max_rate_ip_qs" );' | tail -n 1)
check B0 "the limits as shipped" "$LIMIT_USER $LIMIT_IP" "10 20"
FLOOD=$(FROM=203.0.113.10 flood u4 100 110)
check B1 "eleven questions of one account: ten go through" "$(count 201 "$FLOOD") $(count 429 "$FLOOD")" "10 1"
check B2 "the account from another address" "$(FROM=203.0.113.11 flood u4 111 111) $(field code)" "429 easyq_limit"
FLOOD=$(FROM=203.0.113.10 flood u5 120 130)
check B3 "a second account from the first address: the address has ten left" "$(count 201 "$FLOOD") $(count 429 "$FLOOD")" "10 1"
check B4 "a third account from that address" "$(FROM=203.0.113.10 flood u6 140 140) $(field code)" "429 easyq_limit"
check B5 "the third account from an address of its own" "$(FROM=203.0.113.12 flood u6 141 141)" 201
RACE=$(for i in $(seq 150 163); do w=$(word "$i"); echo "FROM=203.0.113.13 req u7 POST /questions '{\"title\":\"The $w of $w asks about $w today\",\"content\":\"$w $w $w.\"}'"; done | at_once)
check B6 "fourteen questions of one account at the same moment: no more than ten go through" "$(count 201 "$RACE")" "[0-9]|10"
forward 1 hour
check B7 "an hour later the account asks again" "$(FROM=203.0.113.10 flood u4 170 170)" 201
check B8 "the tools count what is stored" "$(recounted)" same

# ---------------------------------------------------------------------------------------------------------------------
section "C. Votes: points that were not earned"
claim "Nobody votes on a post of their own (app/votes.php:70); a vote counts once (qa_vote_set, app/votes.php:126-130); a post gives its author 20 points and each vote up 10 (app/options.php: points_post_q 2, points_per_q_voted_up 1, points_multiple 10, points_base 100)."
QC=$(ask u8 "Which answer earns the points of a vote")
check C1 "the author votes on their own question" "$(req u8 POST "/posts/$QC/vote" '{"vote":1}') $(field code)" "403 vote_not_allowed"
check C2 "a vote of more than one" "$(req u9 POST "/posts/$QC/vote" '{"vote":5}') $(field code)" "400 rest_invalid_param"
check C3 "a vote up" "$(req u9 POST "/posts/$QC/vote" '{"vote":1}') $(field votes.up)" "200 1"
check C4 "the same vote again" "$(req u9 POST "/posts/$QC/vote" '{"vote":1}') $(field votes.up)" "200 1"
check C5 "ten votes of one account at the same moment" "$(for i in $(seq 10); do echo "req u10 POST /posts/$QC/vote '{\"vote\":1}'"; done | at_once | tr ' ' '\n' | sort -u | paste -sd' ')" 200
check C6 "the question has two votes, each stored once" "$(req visitor GET "/questions/$QC" > /dev/null; field votes.up) $(sql "SELECT COUNT(*) FROM {p}uservotes WHERE post_id = $QC AND vote = 1")" "2 2"
check C7 "the points of the author: 100, 20 for the question, 20 for two votes" "$(points u8)" 140
check C8 "the vote taken back" "$(req u9 POST "/posts/$QC/vote" '{"vote":0}') $(field votes.up) $(points u8)" "200 1 130"
claim "A new account whose first two votes arrive at the same moment has both counted; the points of an account are one row."
QC2=$(ask u8 "Does a second question earn points as the first")
FIRST=$(for q in $QA $QC $QC2 $AA $(sql "SELECT GROUP_CONCAT(id SEPARATOR ' ') FROM (SELECT id FROM {p}posts WHERE type = 'Q' AND user_id = $(id_of u4) ORDER BY id LIMIT 6) AS six"); do echo "FROM=203.0.113.20 req u11 POST /posts/$q/vote '{\"vote\":1}'"; done | at_once)
check C9 "the first ten votes of an account at the same moment" "$FIRST" "200 200 200 200 200 200 200 200 200 200"
check C13 "the account has ten votes counted" "$(sql "SELECT question_upvotes + answer_upvotes FROM {p}userpoints WHERE user_id = $(id_of u11)")" 10
check C10 "the tools count what is stored" "$(recounted)" same
claim "The votes of a deleted account go with it, and the points they gave (app/users-edit.php, qa_delete_user)."
BEFORE=$(points u8)
wp user delete "$(id_of u10)" --yes > /dev/null
check C11 "the vote of the deleted account is gone" "$(req visitor GET "/questions/$QC" > /dev/null; field votes.up) $(( BEFORE - $(points u8) ))" "1 10"
check C12 "the tools count what is stored" "$(recounted)" same

# ---------------------------------------------------------------------------------------------------------------------
section "D. Sock puppets: many accounts from one address"
claim "easyQ leaves the registration and the login to WordPress (decision 92 of docs/feature-mapping.md, unlike app/limits.php:101 of Question2Answer): an address registers as many accounts as core lets it, and a failed login gets the error of wp-login.php, however many came before."
REGISTERED=""
for i in 1 2 3 4 5 6; do
	REGISTERED+="$(curl -s -o "$L/page.html" -w '%{http_code}' -H 'X-Forwarded-For: 203.0.113.50' --data "user_login=abusesock$i&user_email=abusesock$i@example.org&wp-submit=Register" "$B/wp-login.php?action=register") "
done
check D1 "six registrations from one address: all go through, as core lets them" "${REGISTERED% }" "302 302 302 302 302 302"
check D2 "six accounts exist" "$(wp user list --search='abusesock*' --format=count)" 6
check D3 "a registration from another address" "$(curl -s -o /dev/null -w '%{http_code}' -H 'X-Forwarded-For: 203.0.113.51' --data "user_login=abusesock7&user_email=abusesock7@example.org&wp-submit=Register" "$B/wp-login.php?action=register")" 302
for i in $(seq 20); do curl -s -o /dev/null -H 'X-Forwarded-For: 203.0.113.52' --data "log=abuseu1&pwd=wrong-$i&wp-submit=Log+In" "$B/wp-login.php"; done
curl -s -o "$L/page.html" -H 'X-Forwarded-For: 203.0.113.52' --data "log=abuseu1&pwd=wrong-21&wp-submit=Log+In" "$B/wp-login.php"
check D4 "the twenty-first failed login from one address is told the password is wrong, as core tells it" "$(grep -c 'Too many failed login attempts' "$L/page.html") $(grep -c 'login_error' "$L/page.html")" "0 [1-9][0-9]*"
curl -s -o "$L/page.html" -H 'X-Forwarded-For: 203.0.113.53' --data "log=abuseu1&pwd=wrong-22&wp-submit=Log+In" "$B/wp-login.php"
check D5 "a failed login from another address is told the password is wrong" "$(grep -c 'Too many failed login attempts' "$L/page.html") $(grep -c 'login_error' "$L/page.html")" "0 [1-9][0-9]*"

# ---------------------------------------------------------------------------------------------------------------------
section "E. Flags: hiding a post by reporting it"
claim "A post is hidden when the number of accounts set for it flagged it (app/votes.php:281, qa_flag_set_tohide; easyQ ships 5); a flag counts once per account; an account flags a number of posts per hour (5)."
HIDE_AFTER=$(wp eval 'echo \EasyQ\Settings\Options::get_int( "spam", "flagging_hide_after" ), " ", \EasyQ\Settings\Options::get_int( "spam", "max_rate_user_flags" );' | tail -n 1)
check E0 "the settings as shipped" "$HIDE_AFTER" "5 5"
QE=$(ask u8 "Is a question hidden when enough accounts report it")
check E1 "the author flags their own question" "$(req u8 POST "/posts/$QE/flag" '{"flag":true}') $(field code)" "403 rest_cannot_edit"
check E2 "one account flags twice: the second is refused, one flag" "$(req u1 POST "/posts/$QE/flag" '{"flag":true}') $(req u1 POST "/posts/$QE/flag" '{"flag":true}') $(field code) $(req mod GET "/posts/$QE" > /dev/null; field flags.count)" "200 403 rest_cannot_edit 1"
for u in u2 u3 u4; do req "$u" POST "/posts/$QE/flag" '{"flag":true}' > /dev/null; done
check E3 "four flags: the question is shown" "$(req visitor GET "/questions/$QE") $(req mod GET "/posts/$QE" > /dev/null; field flags.count)" "200 4"
check E4 "the fifth flag hides it" "$(req u5 POST "/posts/$QE/flag" '{"flag":true}') $(field status)" "200 hidden"
check E5 "a visitor no longer finds it" "$(req visitor GET "/questions/$QE") $(field code)" "404 rest_post_invalid_id"
check E6 "a moderator removes the flags and shows it again" "$(req mod DELETE "/posts/$QE/flags") $(req mod POST "/questions/$QE" '{"status":"normal"}') $(field status) $(field flags.count)" "200 200 normal 0"
QE2=$(ask u8 "Do five reports at the same moment hide a question once")
check E7 "five accounts flag at the same moment" "$(for u in u1 u2 u3 u4 u6; do echo "req $u POST /posts/$QE2/flag '{\"flag\":true}'"; done | at_once)" "200 200 200 200 200"
check E8 "the question is hidden with five flags" "$(req mod GET "/posts/$QE2") $(field status) $(field flags.count)" "200 hidden 5"
FLAGS=""
for q in $(sql "SELECT GROUP_CONCAT(id SEPARATOR ' ') FROM (SELECT id FROM {p}posts WHERE type = 'Q' AND user_id = $(id_of u4) ORDER BY id LIMIT 6) AS six"); do FLAGS+="$(FROM=203.0.113.70 req u9 POST "/posts/$q/flag" '{"flag":true}') "; done
check E9 "one account flags six posts in an hour: five go through" "$(count 200 "$FLAGS") $(count 429 "$FLAGS")" "5 1"
EIGHT=$(for q in $(sql "SELECT GROUP_CONCAT(id SEPARATOR ' ') FROM (SELECT id FROM {p}posts WHERE type = 'Q' AND user_id = $(id_of u5) ORDER BY id LIMIT 8) AS eight"); do echo "FROM=203.0.113.71 req u12 POST /posts/$q/flag '{\"flag\":true}'"; done | at_once)
check E11 "one account flags eight posts at the same moment: no more than five go through" "$(count 200 "$EIGHT")" "[0-5]"
check E10 "the tools count what is stored" "$(recounted)" same

# ---------------------------------------------------------------------------------------------------------------------
section "F. Blocks: the blocked user and the second account"
claim "A blocked user reads and writes nothing more (app/users.php:1042-1054 and 1123, 'userblock'); a blocked address stops every account that comes from it from posting ('ipblock', app/limits.php:144), while WordPress decides who registers (decision 92); only who stands above a user blocks them."
check F1 "a user blocks another user" "$(req u1 POST "/users/$(id_of u2)" '{"blocked":true}') $(field code)" "403 rest_cannot_edit"
check F2 "a moderator blocks an administrator" "$(req mod POST "/users/$(id_of admin)" '{"blocked":true}') $(field code)" "404 rest_user_invalid_id"
check F3 "a moderator blocks a user" "$(req mod POST "/users/$(id_of u7)" '{"blocked":true}') $(field blocked)" "200 true"
check F4 "the blocked user asks" "$(FROM=203.0.113.60 flood u7 200 200) $(field code)" "403 easyq_userblock"
check F5 "the blocked user votes" "$(req u7 POST "/posts/$QC/vote" '{"vote":1}') $(field code)" "403 easyq_userblock"
check F6 "the blocked user flags" "$(req u7 POST "/posts/$QC/flag" '{"flag":true}') $(field code)" "403 easyq_userblock"
check F7 "the blocked user reads" "$(req u7 GET "/questions/$QC")" 200
check F8 "a moderator blocks the address of the blocked user" "$(req mod POST /ips/203.0.113.60 '{"blocked":true}') $(field blocked)" "200 true"
check F9 "a second account from that address asks" "$(FROM=203.0.113.60 flood u9 201 201) $(field code)" "403 easyq_ipblock"
check F10 "the second account from that address reads" "$(FROM=203.0.113.60 req u9 GET "/questions/$QC")" 200
check F11 "a new account from that address is registered by core, as WordPress decides (its posts are refused as in F9)" "$(curl -s -o "$L/page.html" -w '%{http_code}' -H 'X-Forwarded-For: 203.0.113.60' --data "user_login=abusesock8&user_email=abusesock8@example.org&wp-submit=Register" "$B/wp-login.php?action=register") $(wp user list --search='abusesock8' --format=count)" "302 1"
check F12 "the second account from another address asks" "$(FROM=203.0.113.61 flood u9 202 202)" 201
# The second is refused either way: with 409 when both read the answer before one hid it, with 403 when it reads it hidden.
check F13 "two moderators hide one answer at the same moment: one does" "$(printf '%s\n' "req mod POST /answers/$AA '{\"status\":\"hidden\"}'" "req admin POST /answers/$AA '{\"status\":\"hidden\"}'" | at_once)" "200 40[39]"
check F14 "the tools count what is stored" "$(recounted)" same

# ---------------------------------------------------------------------------------------------------------------------
section "G. Time: what a day, a month, a quarter and a year leave"
claim "easyQ keeps addresses for the days of its setting (30) and then removes them (IP_Retention, not in Question2Answer); blocks do not end by themselves (app/users.php:1123, app/limits.php:144); the counters of the limits hold one hour."
POSTS=$(sql "SELECT COUNT(*) FROM {p}posts")
WITH_IP=$(sql "SELECT COUNT(*) FROM {p}posts WHERE created_ip IS NOT NULL")
check G1 "day 1: the posts have their addresses" "$WITH_IP" "[1-9][0-9]*"
forward 28 day; helper daily > /dev/null
check G2 "day 29: the addresses are kept" "$(sql "SELECT COUNT(*) FROM {p}posts WHERE created_ip IS NOT NULL")" "$WITH_IP"
forward 2 day; helper daily > /dev/null
check G3 "day 31: no post, no cookie and no limit has an address" "$(sql "SELECT (SELECT COUNT(*) FROM {p}posts WHERE created_ip IS NOT NULL OR last_ip IS NOT NULL) + (SELECT COUNT(*) FROM {p}cookies WHERE created_ip IS NOT NULL OR written_ip IS NOT NULL) + (SELECT COUNT(*) FROM {p}iplimits)")" 0
check G4 "day 31: the posts are all there" "$(sql "SELECT COUNT(*) FROM {p}posts")" "$POSTS"
check G5 "day 31: the blocked user is blocked" "$(FROM=203.0.113.62 flood u7 210 210) $(field code)" "403 easyq_userblock"
check G6 "day 31: the blocked address is blocked" "$(FROM=203.0.113.60 flood u9 211 211) $(field code)" "403 easyq_ipblock"
check G7 "day 31: the account that reached its limit asks again" "$(FROM=203.0.113.10 flood u5 212 212)" 201
forward 60 day; helper daily > /dev/null
check G8 "day 91: the list of questions answers" "$(req visitor GET '/questions&per_page=1')" 200
forward 275 day; helper daily > /dev/null
check G9 "day 366: the question of day 1 is there with its vote" "$(req visitor GET "/questions/$QC") $(field votes.up)" "200 1"
check G10 "day 366: a moderator unblocks the user, who asks again" "$(req mod POST "/users/$(id_of u7)" '{"blocked":false}') $(FROM=203.0.113.62 flood u7 213 213)" "200 201"
check G11 "day 366: the tools count what is stored" "$(recounted)" same

# ---------------------------------------------------------------------------------------------------------------------
section "Z. The site after the run"
check Z1 "errors of PHP and of the database in the log" "$(errors 2>> "$LOG")" 0
check Z2 "the front page answers" "$(curl -s -o /dev/null -w '%{http_code}' "$B/")" 200

finish 73
