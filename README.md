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
- [CI/CD variables](#cicd-variables)
- [Signing in](#signing-in)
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

Everything on the site needs signing in with the admin password, `ADMIN_PASSWORD` in `.env` (see
[Signing in](#signing-in)), as it can see and change your GitLab projects, pipelines, registry images, exports and
CI/CD variables.

## Requirements
- Docker, with Docker Compose.
- A GitLab instance, and an access token for it with the `api` scope (see [Setting it up](#setting-it-up)).

## Running it
1. Copy `.env.tmpl` to `.env`, and fill it in. It only holds the environment, the database's details and the admin
   password: everything else is set up on the site's Settings page.
2. Run `docker compose up --detach --build`.
3. Open the site (on port 80, or wherever `HTTP_LISTEN` in `.env` says), sign in with the admin password, and it takes
   you to its Settings page the first time.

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

Background workers keep the cache up to date, each taking tasks from its own queue
([pgsql-task-queue](https://github.com/programster/package-pgsql-task-queue)), so a slow registry sync never holds up
the pipelines: one for the projects and pipelines, and one for the registry images. A third asks GitLab for the
project exports selected on the Projects page (see [Exporting projects](#exporting-projects)). The container runs them
(`app/scripts/worker.php`), and starts them again if they stop.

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
GitLab can export a project as a `.tar.gz` file, which it then uploads to this site. There are two ways to ask for
exports, and neither ever exports every project without you choosing them:

- **One project:** its page's **Export** button asks GitLab straight away.
- **Several projects:** tick them on the **Projects** page, then **Export selected**. Tick one box, then hold Shift
  and tick another to select every project between them, or use the header's box to select every project shown (the
  **Find** box narrows the list first). The exports worker asks GitLab for one every 10 seconds, to stay within its
  rate limit of 6 project exports a minute, so you don't have to keep the page open. If GitLab refuses one for its
  rate limit anyway, it's asked for again a minute later.

Both ask you to confirm first. The **Exports** page lists the exports GitLab has uploaded, newest first, and those
still waiting to be asked for, and checks for new ones every few seconds. Each export can be downloaded from there, and
any number can be selected in the same ways, and deleted at once.

Each upload is kept, under a name that says which project it's of and when it arrived (in UTC), e.g.
`programster-gitlab-tools.12.2026-11-28T140509Z.tar.gz`, in the `exports` folder beside `docker-compose.yml`. Exports
saved before they were dated (e.g. `12.tar.gz`) are listed too.

Each upload address is signed, and stops working a day after the export was asked for, so nobody else can upload files
here. **Each export is a complete copy of its project**, so only download them where you'd keep the project itself.

GitLab has to be able to reach this site's address (on the Settings page) to upload the exports. The export buttons are
disabled, saying why, while it's an address that only works on this computer, such as `http://localhost:8000`, as
GitLab would fail to upload to it, and email an error. For an address on a local network, your GitLab administrator
may need to allow requests to the local network:
https://docs.gitlab.com/security/webhooks/#allow-requests-to-the-local-network-from-webhooks-and-integrations

## CI/CD variables
Each project's page has a **CI/CD variables** button, which opens a page listing the project's variables, to add,
edit, clone and delete them, without GitLab's narrow side panel. Each opens in a large form with every setting GitLab
has: the key, the environment scope, the type (a variable, or a file, which gets a much larger box for its contents),
the visibility (visible, masked, or masked and hidden), whether it's protected, whether it expands references to other
variables, and its description.

- **Clone** copies a variable into a new one, e.g. to make the production version of a staging variable. The form opens
  with the original's settings and value, to change the key, environment or anything else, and won't save while
  another variable already has that key and environment (GitLab allows one of each).
- **Changing a key** adds a variable with the new key (and the same value), then deletes the old one, as GitLab can't
  rename a variable.
- **Hidden variables:** GitLab never gives a hidden variable's value, so editing one keeps its value unless you type a
  new one, and cloning one needs its value typed in again. Whether a variable is hidden can only be chosen when it's
  created.

Reading and changing variables needs the access token to have the `api` scope, and its user to be at least a
Maintainer of the project.

**Variables are usually secrets**, so anyone with the admin password can read and change them: only give it to people
you'd trust with every variable. To limit what can leak, the list never includes values (a value is only fetched when
its variable is opened, and cleared from the page when the form closes), the browser is told not to store any
response, and values are never cached in the database or written to the logs, which only say which variable changed.

## Signing in
Every page and API endpoint needs signing in with the admin password, `ADMIN_PASSWORD` in `.env`, other than the
sign-in page itself, and the signed addresses GitLab uploads exports to. The container won't start without it, or with
one shorter than 16 characters, so make it long and random, e.g. from `openssl rand -base64 24`. Changing it (and
restarting the container) doesn't sign out browsers that are already signed in, until their sessions end.

- **Sessions:** a session ends after 12 hours without using the site, or 7 days after signing in, whichever is first,
  or when you press **Sign out** in the sidebar. Its cookie can't be read by scripts, isn't sent with requests from
  other sites, and is only sent over HTTPS when the site is reached over HTTPS (including through a reverse proxy that
  sets `X-Forwarded-Proto`).
- **Guessing:** after 5 wrong passwords from one address in 15 minutes, that address has to wait. Behind a reverse
  proxy that doesn't pass on visitors' addresses, that applies to everyone at once. Every wrong password is logged,
  with the address it came from, but never what was typed.
- **Restarting** the container signs everyone out, as sessions are kept in the container.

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
