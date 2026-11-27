GitLab SDK
==========

## Contents
- [About](#about)
- [Requirements](#requirements)
- [Quick start](#quick-start)
- [What it covers](#what-it-covers)
- [Design principles](#design-principles)
- [Testing](#testing)
- [Becoming a package](#becoming-a-package)

## About
A small client for GitLab's REST API (v4), written for Gitlab Tools, and kept apart from the rest of the app (it uses
nothing from it) so it can become a package of its own.

## Requirements
PHP 8.5, with the `curl` and `mbstring` extensions, `guzzlehttp/guzzle` ^7 and `programster/collections` ^4.

## Quick start
```php
use Programster\GitlabSdk\GitlabClient;

$gitlab = GitlabClient::createUsingAccessToken("https://gitlab.example.com", $accessToken);

foreach ($gitlab->fetchProjects() as $project)
{
    foreach ($gitlab->fetchRegistryRepositories($project->getId()) as $repository)
    {
        foreach ($gitlab->fetchRegistryTags($repository) as $tag)
        {
            $isOld = ($tag->getCreatedAt() !== null && $tag->getCreatedAt() < time() - 30 * 86400);

            if ($isOld)
            {
                $gitlab->deleteRegistryTag($tag->getReference());
            }
        }
    }
}
```

## What it covers
- The token's user (`fetchCurrentUser()`) and its own details: scopes and expiry (`fetchCurrentAccessToken()`).
- Projects (`fetchProjects()`, the ones the token's user is a member of with at least a given `AccessLevel`
  with `fetchMemberProjects()`, and `fetchProject()`), and asking GitLab to export one (`requestProjectExport()`).
- CI/CD pipelines and jobs: the pipelines of many projects that changed since a time (`fetchPipelinesOfProjects()`),
  the jobs of one project or many, filtered by `CiStatus` (`fetchProjectJobs()`, `fetchJobsOfProjects()`), and of
  many pipelines (`fetchJobsOfPipelines()`). Each job has its pipeline, and its artifacts' archive, with the address of
  GitLab's page that downloads it.
- Cancelling, retrying and starting jobs (`cancelJob()`, `retryJob()`, `playJob()`), and cancelling and retrying
  pipelines (`cancelPipeline()`, `retryPipeline()`), by a `JobReference` or `PipelineReference`. `Job::isCancelable()`,
  `isRetryable()` and `isPlayable()` (and `Pipeline`'s) say which GitLab allows in their status.
- Issues, across every project or one (`fetchIssues()`, `fetchProjectIssues()`), filtered by `IssueStateFilter`.
- Container registry repositories and tags, with each tag's build time, size and digest (`fetchRegistryRepositories()`,
  `fetchRegistryTags()`), and deleting tags (`deleteRegistryTag()`).

## Design principles
- **The token never appears in a URL.** It's sent in the `PRIVATE-TOKEN` header, as GitLab recommends, so it isn't
  written to access logs. Redirects aren't followed, as Guzzle would send the header on to wherever they point, and a
  "next page" link that isn't on the same GitLab is refused.
- **HTTPS by default.** An `http://` address is refused unless `TransportSecurity::ALLOW_PLAIN_HTTP` is passed.
- **Everything or an exception.** Every list follows GitLab's pagination to the end, and every failure throws an
  `ExceptionGitlab` (`ExceptionGitlabRequestFailed` has the HTTP status, with a hint for 401, 403 and 429), so nothing
  ever returns a partial list or a failure value.
- **Mistakes can't reach GitLab.** A `RegistryTagReference` only accepts tag names Docker would, so a name like `../x`
  can never change which API path is requested.
- **Readonly results, in typed collections.** GitLab's responses are checked field by field, and a missing or mistyped
  field throws `ExceptionUnexpectedResponse`, naming it.
- `createUsingAccessToken()` retries GETs and DELETEs that hit GitLab's rate limit (as long as its `Retry-After` header
  asks, up to a minute) or a gateway error. Things that need a request each (such as each tag's details, or each
  project's jobs) are fetched 10 at a time.

## Testing
The tests run against a fake GitLab (Guzzle's `MockHandler`), checking exactly what would have been sent:

```bash
php -d zend.assertions=1 testing/main.php
```

## Becoming a package
To move it into a package of its own (e.g. `programster/gitlab-sdk`), give it the standard package setup: a
`composer.json` with the requirements above, the tests for every supported PHP version, PHPStan, the GitHub workflow
and the docs. Then require it from Gitlab Tools, in place of the `autoload` entry for `gitlab-sdk/src/`.
