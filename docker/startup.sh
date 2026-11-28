# Please do not manually call this file!
# This script is run by the docker container when it is "run"

set -o errexit -o nounset -o pipefail

ENV_FILE=/var/www/my-site/.env

# Ensure apache is not running, as about to perform migrations.
service apache2 stop || true

# Set how opcache checks for changed files, by the environment. In production, the code in the image can't change, so
# it never checks. In development, the code is mounted from the host, so it checks on every request.
OPCACHE_INI_FILE=/etc/php/8.5/apache2/conf.d/zz-opcache-environment.ini

case "${ENVIRONMENT:-}" in
    production)
        printf "opcache.enable=1\nopcache.validate_timestamps=0\n" > "$OPCACHE_INI_FILE"
        ;;
    dev)
        printf "opcache.enable=1\nopcache.validate_timestamps=1\nopcache.revalidate_freq=0\n" > "$OPCACHE_INI_FILE"
        ;;
    *)
        echo "ENVIRONMENT must be production or dev, so opcache can be set up for it." >&2
        exit 1
        ;;
esac

# Create the .env file on startup, readable only by root and the web server, as it holds the database password.
/usr/bin/php /root/create-env-file.php "$ENV_FILE"
chown root:www-data "$ENV_FILE"
chmod 640 "$ENV_FILE"

# The log file the site falls back to when it can't log to the database, which the web server and cron jobs
# (running as root) both write to.
LOG_DIRECTORY=/var/log/gitlab-tools
mkdir --parents "$LOG_DIRECTORY"
touch "$LOG_DIRECTORY/app-logs.json"
chown --recursive www-data:www-data "$LOG_DIRECTORY"
chmod 750 "$LOG_DIRECTORY"
chmod 640 "$LOG_DIRECTORY/app-logs.json"

# Run migrations before the webserver has started, retrying while the database is still starting up.
MAX_ATTEMPTS=30

for ATTEMPT in $(seq 1 "$MAX_ATTEMPTS")
do
    if /usr/bin/php /var/www/my-site/scripts/migrate.php
    then
        break
    fi

    if [ "$ATTEMPT" -eq "$MAX_ATTEMPTS" ]
    then
        echo "The database still couldn't be migrated after ${MAX_ATTEMPTS} attempts." >&2
        exit 1
    fi

    echo "Couldn't migrate the database yet, so trying again in 2 seconds..." >&2
    sleep 2
done

# Only the web server can write to the exports folder, as it saves the exports GitLab uploads, but everyone can read
# them, e.g. to copy them from the host.
chown www-data:www-data /exports
chmod 755 /exports

# Start the webserver now everything is in place.
service apache2 start

# Start a worker for each task queue, which keep the cache of GitLab's projects, pipelines and registry images up to
# date. Each starts again if it stops.
for QUEUE in $(runuser --user www-data -- /usr/bin/php /var/www/my-site/scripts/worker.php --list-queues)
do
    /bin/bash /root/run-worker.sh "$QUEUE" &
done

# Start the cron service in the foreground.
# We don't run apache in the foreground, so that we can restart apache without the container exiting.
cron -f
