Gitlab Tools
============

## Contents
- [About](#about)
- [Requirements](#requirements)
- [Running it](#running-it)
- [Setting it up](#setting-it-up)
- [The cache, and its workers](#the-cache-and-its-workers)
- [Pipelines](#pipelines)
- [Deleting old registry images](#deleting-old-registry-images)
- [Exporting projects](#exporting-projects)
- [Logs](#logs)
- [Development](#development)
- [Upgrading from the MySQL version](#upgrading-from-the-mysql-version)
- [License](#license)

## About
A small web app for looking after a GitLab instance:

- **Projects**: every project, each with a burndown chart of its estimated hours remaining, its open issues, and a
  button to export it.
- **Issues**: every issue, across all the projects, and a CSV of a project's open issues.
- **Pipelines**: every pipeline in progress across all the projects, and those that finished recently, with their
  jobs, and buttons to cancel, retry and start (manual) jobs and pipelines, and download jobs' artefacts. It checks
  again every 10 seconds (pausing while its tab is hidden), so it never needs reloading.
- **Registry images**: every tagged image in the projects' container registries, which can be filtered by project and
  age, selected (one by one, or every one shown at once), and deleted, to recover space.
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
3. Open the site (on port 80, or wherever `HTTP_LISTEN` in `.env` says), which takes you to its Settings page the
   first time.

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

## The cache, and its workers
The Pipelines and Registry images pages read from a cache of GitLab's projects, pipelines and registry images, kept in
the database, so they load straight away, rather than waiting for GitLab. Asking GitLab for every project's pipelines
can take seconds to minutes on a large instance, as it can only list them one project at a time.

Two background workers keep the cache up to date, each taking tasks from its own queue
([pgsql-task-queue](https://github.com/programster/package-pgsql-task-queue)), so a slow registry sync never holds up
the pipelines. The container runs them (`app/scripts/worker.php`), and starts them again if they stop.

| What | Synced | How |
| --- | --- | --- |
| Projects | every 10 minutes | Every project the token can see, noting whose pipelines it can see: all of them for an administrator's token, otherwise those its user is at least a Reporter in. |
| Pipelines | every 3 seconds while the Pipelines page is open, and every 5 minutes otherwise | Each project with CI/CD (that isn't archived) is asked for the pipelines that changed since the last sync, and then each of those, and each still in progress, for its jobs. A project's first sync looks back 6 hours, and for its running and waiting jobs. |
| Registry images | every hour, or with the page's **Sync now** button | Every tag of every project with a registry, a project at a time. A project GitLab gives an error for keeps its old images, and the page says which. |

Each wait is from when the last sync finished, so a slow GitLab is never asked again before it has answered. The
Logs page has a warning for each new reason a sync fails, and a note when it works again.

Saving the settings for a different GitLab address empties the cache, in the same transaction, and the workers fill it
again from the new one. A sync that was running for the old address throws away what it fetched. Changing only the
access token keeps the cache, and syncs the projects again straight away, as the token may see different ones.

## Pipelines
The **Pipelines** page is laid out as GitLab's own list of pipelines, with each pipeline's status, number, commit,
branch and who started it, a circle for each stage (a green tick for passed, a red cross for failed, and so on), and
its buttons on the right. Clicking a stage's circle lists its jobs, each with its own status and button. It shows two
tables:

- **In progress**: pipelines that are running, or waiting to run, as GitLab counts them.
- **Finished recently**: pipelines that changed in the last 15 minutes, hour or 6 hours (chosen on the page), up to
  the newest 25. This includes pipelines waiting for someone to start a manual job (e.g. a deployment), with its
  **Run** button, as nothing in them is running.

The buttons are those GitLab's own pages have: **Cancel** a job (or a whole pipeline) that's running or waiting,
**Run** a manual job, **Retry** a finished job, or a pipeline's failed and cancelled jobs, and download a job's
**Artefacts**. Each action is logged on the Logs page.

- The actions need the access token to have the `api` scope, and its user to be allowed to do them in GitLab (at least
  a Developer, and allowed to deploy to any protected environment). If GitLab refuses, the page says why.
- **Artefacts** downloads from GitLab's own page, so the browser needs to be signed in to GitLab. The site never hands
  out its access token, and doesn't download artefacts itself.

The page reads the pipelines from the cache (see below), as JSON, every 3 seconds while it's open, so it shows
straight away and keeps up. Each answer updates the lists in place, changing only what changed, so the page never
reloads, flickers, or loses what's under the mouse or has focus. Its status says when the pipelines were last fetched from GitLab, and if GitLab couldn't be
asked, the page says why, and goes on showing what it last fetched. The buttons update the cache themselves, so the page
shows what they did straight away.

## Deleting old registry images
On the **Registry images** page, the images load from the cache, which says when they were last synced from GitLab.
**Sync now** syncs them straight away, showing its progress, and each project's images as they arrive. Deleting an
image removes it from the cache too. Then, for example, to delete everything built more than 30 days ago:

1. Enter 30 in "Built more than ... days ago".
2. Tick the checkbox in the table's header, which selects every image shown, and untick any to keep.
3. Click **Delete selected**, and confirm.

The images can also be filtered to those built less than so many days ago, or between two dates (in UK time), and
the filters combine, e.g. "more than 30 and less than 90 days ago". Clicking a column's heading sorts the table by it,
clicking it again reverses the order, and clicking it a third time goes back to oldest first.

Only images that are shown can be selected: changing the filters unselects any they hide. Images GitLab can't date
(e.g. multi-architecture images) never match an age or date filter. If some of the selected tags point to the same image as
tags that aren't selected, the confirmation says so.

**Deleting a tag doesn't free any space by itself.** The registry's garbage collection removes the image's layers:
on a self-managed GitLab, an administrator has to run it (`gitlab-ctl registry-garbage-collect`), unless the registry
uses GitLab's metadata database, whose online garbage collection does it automatically.

## Exporting projects
A project's **Export** button, on its page, asks GitLab to export it, after asking you to confirm, and saying where
it'll be uploaded. GitLab exports it in the background, and uploads it to `exports/{project ID}.tar.gz`. Each upload
address is signed, so nobody else can upload files there. There's deliberately no way to export every project at once.

GitLab has to be able to reach this site's address (on the Settings page) to upload the export. The Export button is
disabled, saying why, while it's an address that only works on this computer, such as `http://localhost:8000`, as
GitLab would fail to upload to it, and email an error. For an address on a local network, your GitLab administrator
may need to allow requests to the local network:
https://docs.gitlab.com/security/webhooks/#allow-requests-to-the-local-network-from-webhooks-and-integrations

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
- The pages are styled by `app/public_html/css/site.css` alone, with no CSS framework: its design tokens (colours,
  sizes and spacing, with a light and a dark theme that follow the operating system's) are at the top, and its
  components (e.g. `.btn`, `.badge`, `.table`, `.pipeline`) below, which only use the tokens.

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
