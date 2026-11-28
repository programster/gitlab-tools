# Built from the repository's root, which is the build's context, so every COPY is relative to it, e.g.:
#   docker build --file docker/Dockerfile .
# docker/Dockerfile.dockerignore keeps secrets, exports and anything built on the host out of the image.


# Compile the front end's TypeScript into ES modules.
FROM node:24-slim AS frontend
WORKDIR /build
COPY app/package.json app/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY app/tsconfig.json ./
COPY app/ts ./ts
RUN npm run build


FROM ubuntu:26.04

# Don't prompt for the timezone etc.
ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
    && apt-get dist-upgrade --yes \
    && apt-get install --yes --no-install-recommends \
        apache2 \
        ca-certificates \
        composer \
        cron \
        libapache2-mod-php8.5 \
        php8.5-cli \
        php8.5-curl \
        php8.5-mbstring \
        php8.5-pgsql \
        unzip \
    && rm --recursive --force /var/lib/apt/lists/*

RUN a2enmod php8.5 rewrite headers

EXPOSE 80

# Have a volume for all the exports to go in.
VOLUME /exports

# Set Apache's environment variables, so it works straight away.
ENV APACHE_RUN_USER=www-data
ENV APACHE_RUN_GROUP=www-data
ENV APACHE_LOG_DIR=/var/log/apache2
ENV APACHE_LOCK_DIR=/var/lock/apache2
ENV APACHE_PID_FILE=/var/run/apache2/apache2.pid


###### Update the PHP and Apache settings #########

# Never show errors to visitors, as they can reveal paths and settings. index.php turns them on when ENVIRONMENT is
# "dev". They're still logged to Apache's error log.
RUN sed --in-place 's;^display_errors = .*;display_errors = Off;' /etc/php/8.5/apache2/php.ini \
    && sed --in-place 's;^display_startup_errors = .*;display_startup_errors = Off;' /etc/php/8.5/apache2/php.ini \
    && sed --in-place 's;^expose_php = .*;expose_php = Off;' /etc/php/8.5/apache2/php.ini

# Deleting a large batch of registry images can take a while. Anything longer runs in the workers, from the CLI, which
# has no time limit.
RUN sed --in-place 's;^max_execution_time = .*;max_execution_time = 600;' /etc/php/8.5/apache2/php.ini

# Don't tell visitors which versions of Apache and Ubuntu are running.
RUN sed --in-place 's;^ServerTokens .*;ServerTokens Prod;' /etc/apache2/conf-available/security.conf \
    && sed --in-place 's;^ServerSignature .*;ServerSignature Off;' /etc/apache2/conf-available/security.conf


# Add the startup script to the container, which runs when the container starts.
COPY docker/startup.sh /root/startup.sh
COPY docker/run-worker.sh /root/run-worker.sh
COPY docker/create-env-file.php /root/create-env-file.php

# Update our Apache sites available with the config we created.
COPY docker/apache-config.conf /etc/apache2/sites-enabled/000-default.conf

COPY docker/crons.conf /root/crons.conf
RUN crontab /root/crons.conf

# Install the PHP packages before adding the site, so a change to the site doesn't install them again.
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY app/composer.json app/composer.lock /var/www/my-site/
RUN composer install --working-dir=/var/www/my-site --no-dev --no-autoloader --no-interaction --no-progress

# Add the site's files, and the front end compiled above. They stay owned by root, so the web server can't change them.
COPY app /var/www/my-site
COPY --from=frontend /build/public_html/js /var/www/my-site/public_html/js
# The code in the image can't change, so every class is found from a list made now, with no file checks.
RUN composer dump-autoload --working-dir=/var/www/my-site --no-dev --classmap-authoritative --no-interaction

# Execute the container's startup script, which starts the services.
CMD ["/bin/bash", "/root/startup.sh"]
