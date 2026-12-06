#!/usr/bin/env bash
# Makes the development site of wp-env new for a run of the abuse catalogue, and puts it back.
# setup.sh start: saves the database of the site, makes the site new, makes the accounts.
# setup.sh end: puts the saved database back.
set -uo pipefail
source "$(dirname "$0")/lib.sh"
umask 077

case "${1:-}" in
	start)
		[[ -e "$L/before.sql" ]] && { echo "A run did not put the site back: $L/before.sql is there. Run '$0 end' first." >&2; exit 1; }
		wp db export - > "$L/before.sql" || exit 1
		grep -q "CREATE TABLE" "$L/before.sql" || { rm -f "$L/before.sql"; echo "The database was not saved." >&2; exit 1; }
		(cd "$P" && npx wp-env clean development > /dev/null 2>&1) || exit 1
		wp plugin activate easyq > /dev/null
		wp rewrite structure '/%postname%/' > /dev/null
		wp option update users_can_register 1 > /dev/null
		# The application passwords of the accounts of this run; gone with the site at the end.
		( wp eval-file "$HELPER" accounts abuse | grep -E '^(admin|mod|u[0-9]+) ' > "$L/accounts.txt" )
		[[ $(wc -l < "$L/accounts.txt") == 14 ]] || { echo "The accounts were not made." >&2; exit 1; }
		;;
	end)
		[[ -s "$L/before.sql" ]] || { echo "Nothing saved to put back." >&2; exit 1; }
		(cd "$P" && npx wp-env run cli wp db query < "$L/before.sql" > /dev/null 2>&1) || exit 1
		wp cache flush > /dev/null
		rm -f "$L/before.sql" "$L/accounts.txt"
		;;
	*) echo "Usage: $0 start|end" >&2; exit 64 ;;
esac
