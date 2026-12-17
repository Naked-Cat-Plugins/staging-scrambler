#!/usr/bin/env bash
#
# A throwaway WordPress + WooCommerce install for the tests that run the tools for real (the full
# run, the login wall, the wp-admin screen). Never run those tests against a site with real data.
#
#   tests/bin/temp-install.sh create    download WordPress, create the database, install WooCommerce
#                                       and link this plugin into it
#   tests/bin/temp-install.sh serve     start PHP's web server on the install (in the background)
#   tests/bin/temp-install.sh stop      stop the web server
#   tests/bin/temp-install.sh destroy   stop, drop the database, delete the folder
#   tests/bin/temp-install.sh env       print the variables the test runner needs
#
# Settings (environment variables):
#   NSS_DB_HOST   MySQL host, e.g. localhost:/path/to/mysqld.sock (required)
#   NSS_DB_USER   default root
#   NSS_DB_PASS   default root
#   NSS_DB_NAME   default nss_temp_install
#   NSS_DIR       default $TMPDIR/nss-temp-install
#   NSS_PORT      default 8891
#
# Requires WP-CLI and PHP 7.4 or newer.

set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "$0")/../.." && pwd -P)"
PLUGIN="$(basename "$PLUGIN_DIR")"
DB_USER="${NSS_DB_USER:-root}"
DB_PASS="${NSS_DB_PASS:-root}"
DB_NAME="${NSS_DB_NAME:-nss_temp_install}"
DIR="${NSS_DIR:-${TMPDIR:-/tmp}/nss-temp-install}"
DIR="${DIR%/}"
# Resolve symlinks (on macOS, /var is /private/var): WP-CLI keeps the path it is given and the web server
# resolves it, so the plugin would see two folders and never find the copy confirmed on a web request.
mkdir -p "$(dirname "$DIR")"
DIR="$(cd "$(dirname "$DIR")" && pwd -P)/$(basename "$DIR")"
PORT="${NSS_PORT:-8891}"
URL="http://127.0.0.1:$PORT"
PIDFILE="$DIR.server.pid"

wpc() { wp --path="$DIR" --skip-themes "$@"; }
# Create or drop the database with PHP, without the mysql client WP-CLI's db commands need.
db() {
	php -r '
		list( $host, $user, $pass, $name, $action ) = array_slice( $argv, 1 );
		$socket = null;
		$port   = null;
		if ( false !== strpos( $host, ":" ) ) {
			list( $host, $rest ) = explode( ":", $host, 2 );
			if ( is_numeric( $rest ) ) { $port = (int) $rest; } else { $socket = $rest; }
		}
		$db = new mysqli( $host, $user, $pass, "", $port, $socket );
		$db->query( "create" === $action ? "CREATE DATABASE IF NOT EXISTS `$name`" : "DROP DATABASE IF EXISTS `$name`" ) || exit( 1 );
	' "$NSS_DB_HOST" "$DB_USER" "$DB_PASS" "$DB_NAME" "$1"
}
die() { echo "temp-install.sh: $*" >&2; exit 1; }

create() {
	[ -n "${NSS_DB_HOST:-}" ] || die "set NSS_DB_HOST"
	[ ! -e "$DIR" ] || die "$DIR exists: destroy it first"
	mkdir -p "$DIR"
	wp core download --path="$DIR" --skip-content --quiet
	wp config create --path="$DIR" --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASS" --dbhost="$NSS_DB_HOST" --skip-check --quiet
	mkdir -p "$DIR/wp-content/plugins" "$DIR/wp-content/themes" "$DIR/wp-content/mu-plugins"
	db create
	wpc core install --url="$URL" --title="Temp Shop" --admin_user=admin --admin_password="$(openssl rand -hex 16)" --admin_email=admin@example.com --skip-email
	wpc theme install storefront --activate --quiet
	wpc plugin install woocommerce --activate --quiet
	ln -s "$PLUGIN_DIR" "$DIR/wp-content/plugins/$PLUGIN"
	# Shop basics: a currency, a country, bank transfer, and a fake online gateway.
	wpc rewrite structure '/%postname%/' --quiet
	wpc option update woocommerce_default_country "PT"
	wpc option update woocommerce_currency "EUR"
	wpc option update woocommerce_coming_soon "no"
	wpc option update woocommerce_onboarding_profile '{"skipped":true}' --format=json
	cp "$PLUGIN_DIR/tests/fixtures/fake-online-gateway.php" "$DIR/wp-content/mu-plugins/"
	wpc option update woocommerce_bacs_settings '{"enabled":"yes","title":"Direct bank transfer"}' --format=json
	wpc wc --user=admin tool run install_pages >/dev/null 2>&1 || true
	# Marker: the end-to-end tests run only on an install that has it.
	touch "$DIR/.nss-temp-install"
	echo "Created $DIR at $URL"
}

serve() {
	[ -d "$DIR" ] || die "no install at $DIR: create it first"
	stop >/dev/null 2>&1 || true
	# Several workers, so requests the install makes to itself (cron, Action Scheduler) do not wait forever.
	PHP_CLI_SERVER_WORKERS=4 nohup wp --path="$DIR" server --host=127.0.0.1 --port="$PORT" >"$DIR.server.log" 2>&1 &
	echo $! >"$PIDFILE"
	for _ in $(seq 1 50); do
		curl -s -o /dev/null "$URL/wp-login.php" && { echo "Serving $URL"; return; }
		sleep 0.2
	done
	die "the server did not start: see $DIR.server.log"
}

stop() {
	if [ -f "$PIDFILE" ]; then
		pkill -P "$(cat "$PIDFILE")" 2>/dev/null || true
		kill "$(cat "$PIDFILE")" 2>/dev/null || true
		rm -f "$PIDFILE"
	fi
	# PHP's server workers outlive their parent: stop whatever serves this install on this port.
	pkill -f "php -S 127.0.0.1:$PORT -t $DIR" 2>/dev/null || true
}

destroy() {
	stop
	if [ -d "$DIR" ]; then
		[ -z "${NSS_DB_HOST:-}" ] || db drop || true
		rm -f "$DIR/wp-content/plugins/$PLUGIN"
		rm -rf "$DIR" "$DIR.server.log"
	fi
	echo "Destroyed $DIR"
}

case "${1:-}" in
	create) create ;;
	serve) serve ;;
	stop) stop ;;
	destroy) destroy ;;
	env) echo "NAKEDCAT_TESTS_WP_ROOT=$DIR NAKEDCAT_TESTS_URL=$URL" ;;
	*) sed -n '3,22p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac
