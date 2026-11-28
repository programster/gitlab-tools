# Please do not manually call this file!
# startup.sh runs this for each of the task queues (from "php worker.php --list-queues"), in the background. It runs
# the queue's worker as the web server's user, and starts it again 5 seconds after it stops, e.g. after it lost the
# database connection, or when the database isn't up yet.

set -o errexit -o nounset -o pipefail

QUEUE="$1"

while true
do
    runuser --user www-data -- /usr/bin/php /var/www/my-site/scripts/worker.php "$QUEUE" || true
    sleep 5
done
