Gitlab Tools
============

## Contents
- [About](#about)
- [Requirements](#requirements)
- [Running it](#running-it)
- [Setting it up](#setting-it-up)
- [Pipelines](#pipelines)
- [Deleting old registry images](#deleting-old-registry-images)
- [Exporting projects](#exporting-projects)
- [Logs](#logs)
- [Development](#development)
- [Upgrading from the MySQL version](#upgrading-from-the-mysql-version)
- [License](#license)

## About
A small web app for looking after a GitLab instance:

- **Projects**: every project, each with a burndown chart of its estimated hours remaining, and its open issues.
- **Issues**: every issue, across all the projects, and a CSV of a project's open issues.
- **Pipelines**: every pipeline in progress across all the projects, and those that finished recently, with their
  jobs, and buttons to cancel, retry and start (manual) jobs and pipelines, and download jobs' artefacts. It checks
  again every 10 seconds (pausing while its tab is hidden), so it never needs reloading.
- **Registry images**: every tagged image in the projects' container registries, which can be filtered by project and
  age, selected (one by one, or every one shown at once), and deleted, to recover space.
- **Export everything**: asks GitLab to export every project, and upload the exports here.
- **Logs**: what the site has logged, such as errors, and the images it deleted.
- **Settings**: the connection to GitLab, which the site takes you through the first time it's used.

The code that talks to GitLab's API is kept apart, in [`app/gitlab-sdk`](app/gitlab-sdk/README.md), so it can become a
package of its own.

**The site has no sign-in**, so anyone who can reach it can delete registry images and change its settings. Only run it
somewhere only trusted people can reach, e.g. behind a VPN, or a reverse proxy that asks for a login.

## Requirements
- Docker, with Docker Compose.
- A GitLab instance, and an access token for it with the `api` scope (see [Setting it up](#setting-it-up)).

## Running it
1. Copy `.env.tmpl` to `.env`, and fill it in. It only holds the environment and the database's details: everything
   else is set up on the site's Settings page.
2. Run `docker compose up --detach --build`.
3. Open the site (port 80), which takes you to its Settings page the first time.

The database is PostgreSQL 19, in the `database` service, with its data in the `gitlab-tools-postgres` volume. The
site runs its database migrations each time its container starts.

## Setting it up
The first time the site is opened, every page takes you to its Settings page, which steps through:

1. **Connecting to GitLab**: its address, and an access token. Create a personal access token in GitLab (the page
   links to the right place in your GitLab), with the `api` scope, which deleting images and requesting exports need.
   `read_api` is enough to only look. For every project to be listed, it needs to be an administrator's token.
   **Test connection** says who the token belongs to, its scopes and when it expires, and warns about anything that'll
   stop part of the site working.
2. **This site's address**, which GitLab uploads project exports to, so it must be able to reach it.

Saving tests the connection again, and refuses settings that don't work.

GitLab makes access tokens expire, by default within a year. When the token expires, the pages say GitLab responded
with 401: create a new token, and enter it on the Settings page. The saved token is never shown or sent back to the
browser, and changing GitLab's address means entering the token again, so it's never sent to another server.

The address must start with `https://`, as the token is sent with every request. For a GitLab on a trusted network
without HTTPS, tick "Allow a plain http:// address".

## Pipelines
The **Pipelines** page shows two tables:

- **In progress**: pipelines that are running, waiting to run, or waiting for someone to start a manual job.
- **Finished recently**: pipelines that finished in the last 15 minutes, hour or 6 hours (chosen on the page), up to
  the newest 25.

Each pipeline lists its jobs, with the buttons GitLab's own pages have: **Cancel** a job (or a whole pipeline) that's
running or waiting, **Run** a manual job, **Retry** a finished job, or a pipeline's failed and cancelled jobs, and
download a job's **Artefacts**. Each action is logged on the Logs page.

- The actions need the access token to have the `api` scope, and its user to be allowed to do them in GitLab (at least
  a Developer, and allowed to deploy to any protected environment). If GitLab refuses, the page says why.
- **Artefacts** downloads from GitLab's own page, so the browser needs to be signed in to GitLab. The site never hands
  out its access token, and doesn't download artefacts itself.

GitLab can only list pipelines one project at a time, so each check asks every project with CI/CD (that isn't
archived) for its pipelines that changed recently, and for its running and waiting jobs (which finds pipelines that
have been running since before then), and then each pipeline shown for its jobs, 10 requests at a time. With an
administrator's token, that's every project on the instance. Otherwise it's every project the token's user is at least
a Reporter in, as other projects' jobs can be hidden from them.

So while the page is open, GitLab gets about two requests per project, plus one per pipeline shown, every 10 seconds.
GitLab's default rate limit for an authenticated user is 2,000 API requests a minute, which that stays within for a
hundred or so projects, but close the tab (or switch away from it, which pauses it) when it's not needed on an instance
with many more.

## Deleting old registry images
On the **Registry images** page, the images load project by project. Then, for example, to delete everything built
more than 30 days ago:

1. Enter 30 in "Built more than ... days ago".
2. Tick the checkbox in the table's header, which selects every image shown, and untick any to keep.
3. Click **Delete selected**, and confirm.

Only images that are shown can be selected: changing the filters unselects any they hide. Images GitLab can't date
(e.g. multi-architecture images) never match an age filter. If some of the selected tags point to the same image as
tags that aren't selected, the confirmation says so.

**Deleting a tag doesn't free any space by itself.** The registry's garbage collection removes the image's layers:
on a self-managed GitLab, an administrator has to run it (`gitlab-ctl registry-garbage-collect`), unless the registry
uses GitLab's metadata database, whose online garbage collection does it automatically.

## Exporting projects
**Export everything** (or `/projects/{id}/export` for one project) asks GitLab to export the projects. GitLab exports
each in the background, and uploads it to `exports/{project ID}.tar.gz`. Each upload address is signed, so nobody else
can upload files there.

For an address on a local network, your GitLab administrator may need to allow requests to the local network:
https://docs.gitlab.com/security/webhooks/#allow-requests-to-the-local-network-from-webhooks-and-integrations

GitLab rate limits exports, so some may be refused when exporting many projects at once: the page says which, and why.

## Logs
The site logs to the `log` table with [pgsql-logger](https://github.com/programster/package-pgsql-logger), or to
`/var/log/gitlab-tools/app-logs.json` in its container while the database can't be logged to. The **Logs** page lists
them, newest first, filtered by level, time and message, and each log's page shows its context. A cron job deletes the
logs older than 90 days every night.

## Development
- `docker compose --file docker-dev-compose.yml up --detach --build` mounts `app/` into the container, so changes show
  straight away.
- Run `composer install` and `npm ci` in `app/` once, and `npm run watch` there, which compiles the TypeScript in
  `app/ts` into ES modules in `app/public_html/js` as it changes. The production image compiles it itself.
- The GitLab SDK's tests run against a fake GitLab, with no network or token:
  `php -d zend.assertions=1 app/gitlab-sdk/testing/main.php`

## Upgrading from the MySQL version
This version uses PostgreSQL rather than MySQL (MariaDB), and keeps the connection to GitLab in the database:

1. In `.env`, replace the `MYSQL_*` settings with the `POSTGRES_*` ones in `.env.tmpl`. `GITLAB_URL`,
   `GITLAB_ACCESS_TOKEN` and `PUBLIC_URL` are no longer read, and can be removed.
2. Enter the GitLab connection on the Settings page, which the site takes you to.

The burndown charts' progress logs from MySQL aren't copied across. The old `gitlab-tools` MariaDB volume is left
alone, so remove it once you no longer need it.

Exports are now saved as received, as `{project ID}.tar.gz`, rather than decompressed into `{project ID}.gzip`.

## License
[MIT](LICENSE)
