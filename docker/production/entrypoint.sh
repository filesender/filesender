#!/bin/sh
set -eu

# Mail: FileSender sends through the system mailer, so the container needs a
# sendmail compatible command. msmtp is installed and configured from env.
if [ -n "${SMTP_HOST:-}" ]; then
    {
        echo "defaults"
        echo "auth on"
        echo "tls on"
        echo "tls_starttls ${SMTP_STARTTLS:-on}"
        echo "tls_trust_file /etc/ssl/certs/ca-certificates.crt"
        echo "logfile /dev/stdout"
        echo "host ${SMTP_HOST}"
        echo "port ${SMTP_PORT:-587}"
        if [ -n "${SMTP_USER:-}" ]; then
            echo "user ${SMTP_USER}"
            echo "password ${SMTP_PASSWORD:-}"
        fi
        if [ -n "${MAIL_FROM:-}" ]; then
            echo "from ${MAIL_FROM}"
        fi
        if [ -n "${SMTP_FROM_OVERRIDE:-}" ]; then
            echo "set_from_header ${SMTP_FROM_OVERRIDE}"
        fi
    } > /etc/msmtprc
    chmod 600 /etc/msmtprc
fi

# Wait for the database before rendering config and touching the schema.
if [ -n "${DB_HOST:-}" ]; then
    tries=0
    while :; do
        # One line of output, either empty on success or the driver error. The
        # exception handler is off so a refused login returns an error we can
        # read instead of a fatal error with a stack trace.
        if err=$(php -r '
            mysqli_report(MYSQLI_REPORT_OFF);
            $h = getenv("DB_HOST"); $p = getenv("DB_PORT") ?: 3306;
            $u = getenv("DB_USERNAME"); $w = getenv("DB_PASSWORD");
            $c = @mysqli_connect($h, $u, $w, "", (int)$p);
            if (!$c) { fwrite(STDERR, mysqli_connect_error()); exit(1); }
        ' 2>&1); then
            break
        fi
        tries=$((tries + 1))
        case "$err" in
            *"Access denied"*)
                # The server answered, so waiting cannot help. Say what is wrong
                # and stop, rather than retrying for two minutes and then
                # claiming the database is unreachable.
                echo "database at ${DB_HOST} refused the login: ${err}" >&2
                echo "check DB_USERNAME and DB_PASSWORD in .env; on an existing volume they must match the credentials the database was created with" >&2
                exit 1
                ;;
        esac
        if [ "$tries" -ge 90 ]; then
            echo "database at ${DB_HOST} not reachable after ${tries} tries: ${err}" >&2
            exit 1
        fi
        echo "waiting for database at ${DB_HOST} (${tries}/90)"
        sleep 2
    done
fi

php /usr/local/bin/render-config.php

# The upgrade script is idempotent, it creates the schema on an empty database
# and applies the migrations on an existing one.
if [ "${RUN_DB_UPGRADE:-1}" = "1" ] && [ -n "${DB_HOST:-}" ]; then
    echo "running database upgrade"
    php /opt/filesender/scripts/upgrade/database.php
fi

# The files volume is often mounted fresh, make sure the application user owns
# the directories it has to write to.
mkdir -p /opt/filesender/files /opt/filesender/tmp /opt/filesender/log
chown -R www-data:www-data /opt/filesender/files /opt/filesender/tmp /opt/filesender/log || true

exec "$@"
