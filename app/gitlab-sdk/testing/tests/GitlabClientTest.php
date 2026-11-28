<?php

/*
 * Tests GitlabClient against a fake GitLab: what it sends, how it reads the responses, and that it refuses mistakes.
 */

declare(strict_types = 1);

use GuzzleHttp\Client;
use Programster\GitlabSdk\Collections\ProjectCollection;
use Programster\GitlabSdk\Enums\AccessLevel;
use Programster\GitlabSdk\Enums\CiStatus;
use Programster\GitlabSdk\Enums\CiVariableType;
use Programster\GitlabSdk\Enums\CiVariableVisibility;
use Programster\GitlabSdk\Enums\IssueState;
use Programster\GitlabSdk\Enums\IssueStateFilter;
use Programster\GitlabSdk\Enums\TransportSecurity;
use Programster\GitlabSdk\Exceptions\ExceptionGitlabRequestFailed;
use Programster\GitlabSdk\Exceptions\ExceptionInvalidArgument;
use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\GitlabClient;
use Programster\GitlabSdk\Models\CiVariableReference;
use Programster\GitlabSdk\Models\CiVariableSettings;
use Programster\GitlabSdk\Models\JobReference;
use Programster\GitlabSdk\Models\Project;
use Programster\GitlabSdk\Models\PipelineReference;
use Programster\GitlabSdk\Models\RegistryRepository;
use Programster\GitlabSdk\Models\RegistryTagReference;
use Programster\GitlabSdk\Testing\FakeGitlab;
use Programster\GitlabSdk\Testing\SmokeTest;

/** @var SmokeTest $smoke */

$createProjectData = function (int $id, string $registryAccessLevel = "enabled") : array {
    return [
        'id' => $id,
        'name' => "Project {$id}",
        'name_with_namespace' => "Group / Project {$id}",
        'path_with_namespace' => "group/project-{$id}",
        'description' => null,
        'web_url' => FakeGitlab::URL . "/group/project-{$id}",
        'container_registry_access_level' => $registryAccessLevel,
    ];
};

$createTagDetails = function (string $name, ?string $createdAt, ?int $size) : array {
    return [
        'name' => $name,
        'path' => "group/project:{$name}",
        'location' => "registry.example.com/group/project:{$name}",
        'revision' => "abc",
        'short_revision' => "abc",
        'digest' => "sha256:{$name}",
        'created_at' => $createdAt,
        'total_size' => $size,
    ];
};

$createJobData = function (int $id, int $projectId, string $status, ?string $startedAt = null) : array {
    return [
        'id' => $id,
        'name' => "build-{$id}",
        'stage' => "build",
        'status' => $status,
        'ref' => "main",
        'created_at' => "2026-11-27T10:00:00.000Z",
        'started_at' => $startedAt,
        'web_url' => FakeGitlab::URL . "/group/project-{$projectId}/-/jobs/{$id}",
        'user' => ['id' => 5, 'username' => "sam", 'name' => "Sam Smith"],
        'commit' => ['id' => "0123456789abcdef", 'short_id' => "01234567", 'title' => "Fixes the build"],
        'pipeline' => [
            'id' => 900 + $projectId,
            'iid' => 12,
            'project_id' => $projectId,
            'sha' => "0123456789abcdef",
            'ref' => "main",
            'status' => "running",
            'source' => "push",
            'created_at' => "2026-11-27T09:59:00.000Z",
            'updated_at' => "2026-11-27T10:00:00.000Z",
            'web_url' => FakeGitlab::URL . "/group/project-{$projectId}/-/pipelines/" . (900 + $projectId),
        ],
    ];
};

$repository = new RegistryRepository(7, 3, "", "group/project", "registry.example.com/group/project");


$smoke->run("constructor refuses plain http by default, so the token is never sent unencrypted", function () : void {
    $createInsecure = function () : void { new GitlabClient("http://gitlab.example.com", "token", new Client()); };
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createInsecure);
});

$smoke->run("constructor allows plain http only when asked to", function () : void {
    new GitlabClient("http://gitlab.local", "token", new Client(), TransportSecurity::ALLOW_PLAIN_HTTP);
});

$smoke->run("constructor refuses an empty token, or a URL with a query", function () : void {
    $createWithoutToken = function () : void { new GitlabClient(FakeGitlab::URL, "  ", new Client()); };
    $createWithQuery = function () : void { new GitlabClient(FakeGitlab::URL . "?a=b", "token", new Client()); };
    $createWithoutScheme = function () : void { new GitlabClient("gitlab.example.com", "token", new Client()); };
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createWithoutToken);
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createWithQuery);
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createWithoutScheme);
});

$smoke->run("fetchProjects follows every page, with the token in a header, never the URL", function () use (
    $createProjectData
) : void {
    $fake = new FakeGitlab();
    $nextLink = '<' . FakeGitlab::API_URL . '/projects?id_after=2&per_page=100>; rel="next"';
    $fake->queueJson([$createProjectData(1), $createProjectData(2, "disabled")], 200, ['Link' => $nextLink]);
    $fake->queueJson([$createProjectData(3)]);

    $projects = $fake->getClient()->fetchProjects();

    assert(count($projects) === 3);
    assert($projects[0]->getDescription() === "");
    assert($projects[0]->hasContainerRegistry() === true);
    assert($projects[1]->hasContainerRegistry() === false);
    assert($fake->getNumRequests() === 2);

    for ($index = 0; $index < 2; $index++)
    {
        $request = $fake->getRequest($index);
        assert($request->getHeaderLine('PRIVATE-TOKEN') === FakeGitlab::TOKEN);
        assert(!str_contains((string) $request->getUri(), FakeGitlab::TOKEN));
        assert($fake->getOptions($index)['allow_redirects'] === false);
    }

    $firstQuery = $fake->getRequest(0)->getUri()->getQuery();
    assert(str_contains($firstQuery, 'pagination=keyset'));
    assert(str_contains($firstQuery, 'per_page=100'));
    assert(str_contains($fake->getRequest(1)->getUri()->getQuery(), 'id_after=2'));
});

$smoke->run("a next page on another host is refused, so the token isn't sent there", function () use (
    $createProjectData
) : void {
    $fake = new FakeGitlab();
    $fake->queueJson([$createProjectData(1)], 200, ['Link' => '<https://evil.example.com/api/v4/x>; rel="next"']);
    $fetchProjects = function () use ($fake) : void { $fake->getClient()->fetchProjects(); };
    SmokeTest::assertThrows(ExceptionUnexpectedResponse::class, $fetchProjects);
    assert($fake->getNumRequests() === 1);
});

$smoke->run("an expired token gives a 401 with a hint", function () : void {
    $fake = new FakeGitlab();
    $fake->queueJson(['error' => 'invalid_token'], 401);
    $fetchProjects = function () use ($fake) : void { $fake->getClient()->fetchProjects(); };
    $exception = SmokeTest::assertThrows(ExceptionGitlabRequestFailed::class, $fetchProjects);
    assert($exception->getHttpStatus() === 401);
    assert(str_contains($exception->getMessage(), "expired"));
    assert(!str_contains($exception->getMessage(), FakeGitlab::TOKEN));
});

$smoke->run("a redirect isn't followed, and says to check the URL", function () : void {
    $fake = new FakeGitlab();
    $fake->queueRaw(302, "");
    $fetchProject = function () use ($fake) : void { $fake->getClient()->fetchProject(1); };
    $exception = SmokeTest::assertThrows(ExceptionGitlabRequestFailed::class, $fetchProject);
    assert(str_contains($exception->getMessage(), "https://"));
    assert($fake->getNumRequests() === 1);
});

$smoke->run("a response that isn't JSON is reported as unexpected", function () : void {
    $fake = new FakeGitlab();
    $fake->queueRaw(200, "<html>not json</html>");
    $fetchProject = function () use ($fake) : void { $fake->getClient()->fetchProject(1); };
    SmokeTest::assertThrows(ExceptionUnexpectedResponse::class, $fetchProject);
});

$smoke->run("fetchProjectIssues reads issues, and asks for the given state", function () : void {
    $fake = new FakeGitlab();

    $issue = [
        'id' => 10,
        'project_id' => 3,
        'title' => "Fix it",
        'description' => null,
        'state' => "opened",
        'web_url' => FakeGitlab::URL . "/group/project/-/issues/1",
        'assignee' => ['name' => "Sam"],
        'labels' => ["bug", "urgent"],
        'time_stats' => [
            'time_estimate' => 3600,
            'total_time_spent' => 0,
            'human_time_estimate' => "1h",
            'human_total_time_spent' => null,
        ],
    ];

    $fake->queueJson([$issue]);
    $issues = $fake->getClient()->fetchProjectIssues(3, IssueStateFilter::OPENED);

    assert(count($issues) === 1);
    assert($issues[0]->getState() === IssueState::OPENED);
    assert($issues[0]->getAssigneeName() === "Sam");
    assert($issues[0]->getLabels() === ["bug", "urgent"]);
    assert($issues[0]->getTimeStats()->getTimeEstimate() === 3600);
    assert($issues[0]->getTimeStats()->getHumanTotalTimeSpent() === "");
    assert($fake->getRequest(0)->getUri()->getPath() === "/api/v4/projects/3/issues");
    assert(str_contains($fake->getRequest(0)->getUri()->getQuery(), "state=opened"));
});

$smoke->run("an issue in an unknown state is reported, rather than guessed at", function () : void {
    $fake = new FakeGitlab();
    $fake->queueJson([['id' => 1, 'state' => "weird"]]);
    $fetchIssues = function () use ($fake) : void { $fake->getClient()->fetchIssues(); };
    SmokeTest::assertThrows(ExceptionUnexpectedResponse::class, $fetchIssues);
});

$smoke->run("fetchRegistryTags fetches each tag's details in order, leaving out one deleted since", function () use (
    $createTagDetails,
    $repository
) : void {
    $fake = new FakeGitlab();
    $fake->queueJson([['name' => "a"], ['name' => "b"], ['name' => "c"]]);
    $fake->queueJson($createTagDetails("a", "2026-01-02T03:04:05.123Z", 1000));
    $fake->queueJson(['message' => "404 Tag Not Found"], 404);
    $fake->queueJson($createTagDetails("c", null, null));

    $tags = $fake->getClient()->fetchRegistryTags($repository);

    assert(count($tags) === 2);
    assert($tags[0]->getName() === "a");
    assert($tags[0]->getCreatedAt() === gmmktime(3, 4, 5, 1, 2, 2026));
    assert($tags[0]->getTotalSize() === 1000);
    assert($tags[0]->getDigest() === "sha256:a");
    assert($tags[0]->getReference()->getProjectId() === 3);
    assert($tags[0]->getReference()->getRepositoryId() === 7);
    assert($tags[1]->getName() === "c");
    assert($tags[1]->getCreatedAt() === null);
    assert($fake->getRequest(1)->getUri()->getPath() === "/api/v4/projects/3/registry/repositories/7/tags/a");
    assert($fake->getRequest(1)->getHeaderLine('PRIVATE-TOKEN') === FakeGitlab::TOKEN);
});

$smoke->run("fetchRegistryTags reports a tag whose details fail", function () use ($repository) : void {
    $fake = new FakeGitlab();
    $fake->queueJson([['name' => "a"]]);
    $fake->queueJson(['message' => "boom"], 500);
    $fetchTags = function () use ($fake, $repository) : void { $fake->getClient()->fetchRegistryTags($repository); };
    $exception = SmokeTest::assertThrows(ExceptionGitlabRequestFailed::class, $fetchTags);
    assert($exception->getHttpStatus() === 500);
});

$smoke->run("deleteRegistryTag sends a DELETE for exactly that tag", function () : void {
    $fake = new FakeGitlab();
    $fake->queueRaw(200, "");
    $fake->getClient()->deleteRegistryTag(new RegistryTagReference(3, 7, "1.2.0-rc_1"));
    $request = $fake->getRequest(0);
    assert($request->getMethod() === "DELETE");
    assert($request->getUri()->getPath() === "/api/v4/projects/3/registry/repositories/7/tags/1.2.0-rc_1");
});

$smoke->run("deleteRegistryTag reports a protected tag's 403", function () : void {
    $fake = new FakeGitlab();
    $fake->queueJson(['message' => "403 Forbidden"], 403);
    $tag = new RegistryTagReference(3, 7, "latest");
    $deleteTag = function () use ($fake, $tag) : void { $fake->getClient()->deleteRegistryTag($tag); };
    $exception = SmokeTest::assertThrows(ExceptionGitlabRequestFailed::class, $deleteTag);
    assert($exception->getHttpStatus() === 403);
});

$smoke->run("a tag reference refuses names that could change the API path, or aren't valid tags", function () : void {
    $invalidNames = ["", "../x", "a/b", ".hidden", "-x", "a b", str_repeat("a", 129), "a%2F"];

    foreach ($invalidNames as $invalidName)
    {
        $createReference = function () use ($invalidName) : void { new RegistryTagReference(1, 1, $invalidName); };
        SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createReference);
    }

    $createWithBadId = function () : void { new RegistryTagReference(0, 1, "latest"); };
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createWithBadId);
    new RegistryTagReference(1, 1, str_repeat("a", 128));
});

$smoke->run("requestProjectExport asks GitLab to PUT the export to the URL", function () : void {
    $fake = new FakeGitlab();
    $fake->queueJson(['message' => "202 Accepted"], 202);
    $fake->getClient()->requestProjectExport(3, "https://tools.example.com/projects/3/export?signature=abc");
    $request = $fake->getRequest(0);
    parse_str((string) $request->getBody(), $form);
    assert($request->getMethod() === "POST");
    assert($request->getUri()->getPath() === "/api/v4/projects/3/export");
    assert($form['upload']['url'] === "https://tools.example.com/projects/3/export?signature=abc");
    assert($form['upload']['http_method'] === "PUT");
});

$smoke->run("requestProjectExport refuses an upload URL that isn't http or https", function () : void {
    $fake = new FakeGitlab();
    $requestExport = function () use ($fake) : void { $fake->getClient()->requestProjectExport(3, "file:///etc/x"); };
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $requestExport);
    assert($fake->getNumRequests() === 0);
});

$smoke->run("fetchCurrentUser reads who the token belongs to, and whether they're an admin", function () : void {
    $fake = new FakeGitlab();
    $fake->queueJson(['id' => 5, 'username' => "sam", 'name' => "Sam Smith", 'is_admin' => true]);
    $fake->queueJson(['id' => 6, 'username' => "jo", 'name' => "Jo"]);
    $admin = $fake->getClient()->fetchCurrentUser();
    $user = $fake->getClient()->fetchCurrentUser();
    assert($admin->getUsername() === "sam" && $admin->isAdmin() === true);
    assert($user->getName() === "Jo" && $user->isAdmin() === false);
    assert($fake->getRequest(0)->getUri()->getPath() === "/api/v4/user");
});

$smoke->run("fetchCurrentAccessToken reads the token's scopes and expiry date, in UTC", function () : void {
    $fake = new FakeGitlab();
    $fake->queueJson(['id' => 1, 'name' => "tools", 'scopes' => ["api", "read_api"], 'expires_at' => "2027-03-04"]);
    $fake->queueJson(['id' => 2, 'name' => "forever", 'scopes' => ["read_api"], 'expires_at' => null]);
    $token = $fake->getClient()->fetchCurrentAccessToken();
    $neverExpires = $fake->getClient()->fetchCurrentAccessToken();
    assert($token->getExpiresAt() === gmmktime(0, 0, 0, 3, 4, 2027));
    assert($token->hasScope("api") === true);
    assert($neverExpires->getExpiresAt() === null);
    assert($neverExpires->hasScope("api") === false);
    assert($fake->getRequest(0)->getUri()->getPath() === "/api/v4/personal_access_tokens/self");
});

$smoke->run("projects say whether their CI/CD is turned off, and whether they're archived", function () use (
    $createProjectData
) : void {
    $fake = new FakeGitlab();
    $withoutCi = [...$createProjectData(2), 'builds_access_level' => "disabled", 'archived' => true];
    $fake->queueJson([$createProjectData(1), $withoutCi]);
    $projects = $fake->getClient()->fetchProjects();
    assert($projects[0]->hasCiCd() === true && $projects[0]->isArchived() === false);
    assert($projects[1]->hasCiCd() === false && $projects[1]->isArchived() === true);
});

$smoke->run("fetchMemberProjects asks for only the projects with at least the given role", function () use (
    $createProjectData
) : void {
    $fake = new FakeGitlab();
    $fake->queueJson([$createProjectData(1)]);
    $projects = $fake->getClient()->fetchMemberProjects(AccessLevel::REPORTER);
    assert(count($projects) === 1);
    assert(str_contains($fake->getRequest(0)->getUri()->getQuery(), "min_access_level=20"));
});

$smoke->run("fetchProjectJobs asks for each status the way GitLab reads a list, and reads each job", function () use (
    $createJobData
) : void {
    $fake = new FakeGitlab();
    $pendingJob = [...$createJobData(2, 3, "pending"), 'user' => null];
    $fake->queueJson([$createJobData(1, 3, "running", "2026-11-27T10:00:05.500Z"), $pendingJob]);

    $jobs = $fake->getClient()->fetchProjectJobs(3, CiStatus::PENDING, CiStatus::RUNNING);

    $request = $fake->getRequest(0);
    assert($request->getUri()->getPath() === "/api/v4/projects/3/jobs");
    assert(str_contains($request->getUri()->getQuery(), "scope%5B%5D=pending&scope%5B%5D=running&"));
    assert(count($jobs) === 2);
    assert($jobs[0]->getStatus() === CiStatus::RUNNING);
    assert($jobs[0]->getStartedAt() === gmmktime(10, 0, 5, 11, 27, 2026));
    assert($jobs[0]->getUser()?->getUsername() === "sam");
    assert($jobs[0]->getCommitTitle() === "Fixes the build");
    assert($jobs[0]->getPipeline()->getId() === 903);
    assert($jobs[0]->getPipeline()->getIid() === 12);
    assert($jobs[0]->getPipeline()->getStatus() === CiStatus::RUNNING);
    assert($jobs[0]->getPipeline()->getCreatedAt() === gmmktime(9, 59, 0, 11, 27, 2026));
    assert($jobs[0]->getPipeline()->getUpdatedAt() === gmmktime(10, 0, 0, 11, 27, 2026));
    assert($jobs[1]->getStartedAt() === null);
    assert($jobs[1]->getUser() === null);
});

$smoke->run("fetchProjectJobs without statuses asks for every job", function () : void {
    $fake = new FakeGitlab();
    $fake->queueJson([]);
    $fake->getClient()->fetchProjectJobs(3);
    assert(!str_contains($fake->getRequest(0)->getUri()->getQuery(), "scope"));
});

$smoke->run("fetchJobsOfProjects asks every project, following each one's pages, in order", function () use (
    $createProjectData,
    $createJobData
) : void {
    $fake = new FakeGitlab();
    $projects = new ProjectCollection(
        Project::createFromApiObject((object) $createProjectData(1)),
        Project::createFromApiObject((object) $createProjectData(2))
    );

    $nextLink = '<' . FakeGitlab::API_URL . '/projects/1/jobs?page=2&per_page=100>; rel="next"';
    $fake->queueJson([$createJobData(11, 1, "running")], 200, ['Link' => $nextLink]);
    $fake->queueJson([$createJobData(21, 2, "pending")]);
    $fake->queueJson([$createJobData(12, 1, "pending")]);

    $jobs = $fake->getClient()->fetchJobsOfProjects($projects, CiStatus::RUNNING);

    $getId = function ($job) : int { return $job->getId(); };
    assert(array_map($getId, $jobs->toArray()) === [11, 12, 21]);
    assert($fake->getNumRequests() === 3);
    assert($fake->getRequest(2)->getUri()->getQuery() === "page=2&per_page=100");

    for ($index = 0; $index < 3; $index++)
    {
        assert($fake->getRequest($index)->getHeaderLine('PRIVATE-TOKEN') === FakeGitlab::TOKEN);
    }
});

$smoke->run("fetchJobsOfProjects reports a project that refuses, rather than leaving it out", function () use (
    $createProjectData,
    $createJobData
) : void {
    $fake = new FakeGitlab();
    $projects = new ProjectCollection(
        Project::createFromApiObject((object) $createProjectData(1)),
        Project::createFromApiObject((object) $createProjectData(2))
    );

    $fake->queueJson([$createJobData(11, 1, "running")]);
    $fake->queueJson(['message' => "403 Forbidden"], 403);
    $fetchJobs = function () use ($fake, $projects) : void { $fake->getClient()->fetchJobsOfProjects($projects); };
    $exception = SmokeTest::assertThrows(ExceptionGitlabRequestFailed::class, $fetchJobs);
    assert($exception->getHttpStatus() === 403);
});

$smoke->run("a job in an unknown status is reported, rather than guessed at", function () use ($createJobData) : void {
    $fake = new FakeGitlab();
    $fake->queueJson([$createJobData(1, 3, "exploded")]);
    $fetchJobs = function () use ($fake) : void { $fake->getClient()->fetchProjectJobs(3); };
    SmokeTest::assertThrows(ExceptionUnexpectedResponse::class, $fetchJobs);
});

$smoke->run("only running and waiting statuses are active", function () : void {
    $isActive = function (CiStatus $status) : bool { return $status->isActive(); };
    $getValue = function (CiStatus $status) : string { return $status->value; };
    $active = array_map($getValue, array_values(array_filter(CiStatus::cases(), $isActive)));
    assert($active === ["created", "waiting_for_resource", "preparing", "pending", "running", "canceling"]);
});

$smoke->run("a job reads its finish time, whether it may fail, and its artifacts' download page", function () use (
    $createJobData
) : void {
    $fake = new FakeGitlab();

    $withArtifacts = [
        ...$createJobData(1, 3, "success", "2026-11-27T10:00:00Z"),
        'finished_at' => "2026-11-27T10:02:00Z",
        'allow_failure' => true,
        'artifacts_file' => ['filename' => "artifacts.zip", 'size' => 2048],
    ];

    $fake->queueJson([$withArtifacts, $createJobData(2, 3, "running")]);
    $jobs = $fake->getClient()->fetchProjectJobs(3);

    assert($jobs[0]->getFinishedAt() === gmmktime(10, 2, 0, 11, 27, 2026));
    assert($jobs[0]->allowsFailure() === true);
    assert($jobs[0]->getArtifactsArchive()?->getFileName() === "artifacts.zip");
    assert($jobs[0]->getArtifactsArchive()?->getSize() === 2048);
    $downloadUrl = FakeGitlab::URL . "/group/project-3/-/jobs/1/artifacts/download";
    assert($jobs[0]->getArtifactsArchive()?->getWebDownloadUrl() === $downloadUrl);
    assert($jobs[1]->getFinishedAt() === null);
    assert($jobs[1]->allowsFailure() === false);
    assert($jobs[1]->getArtifactsArchive() === null);
});

$smoke->run("jobs and pipelines say which actions GitLab allows in their status", function () use (
    $createJobData
) : void {
    $fake = new FakeGitlab();
    $statuses = ["running", "manual", "failed", "success", "scheduled", "canceling"];
    $jobsData = [];

    foreach ($statuses as $index => $status)
    {
        $jobsData[] = $createJobData($index + 1, 3, $status);
    }

    $fake->queueJson($jobsData);
    $describeActions = function ($job) : string {
        return ($job->isCancelable() ? "c" : "") . ($job->isRetryable() ? "r" : "") . ($job->isPlayable() ? "p" : "");
    };

    $actions = array_map($describeActions, $fake->getClient()->fetchProjectJobs(3)->toArray());
    assert($actions === ["c", "p", "r", "r", "cp", ""]);
    assert($fake->getNumRequests() === 1);
});

$smoke->run("job actions POST to exactly that job, and read the job GitLab gives back", function () use (
    $createJobData
) : void {
    $fake = new FakeGitlab();
    $fake->queueJson($createJobData(5, 3, "canceled"));
    $fake->queueJson($createJobData(6, 3, "pending"), 201);
    $fake->queueJson($createJobData(7, 3, "pending"));
    $client = $fake->getClient();

    $cancelled = $client->cancelJob(new JobReference(3, 5));
    $retried = $client->retryJob(new JobReference(3, 5));
    $played = $client->playJob(new JobReference(3, 7));

    assert($cancelled->getStatus() === CiStatus::CANCELED);
    assert($retried->getId() === 6);
    assert($played->getReference()->getJobId() === 7);
    $paths = ["/api/v4/projects/3/jobs/5/cancel", "/api/v4/projects/3/jobs/5/retry", "/api/v4/projects/3/jobs/7/play"];

    foreach ($paths as $index => $path)
    {
        assert($fake->getRequest($index)->getMethod() === "POST");
        assert($fake->getRequest($index)->getUri()->getPath() === $path);
        assert($fake->getRequest($index)->getHeaderLine('PRIVATE-TOKEN') === FakeGitlab::TOKEN);
    }
});

$smoke->run("pipeline actions POST to exactly that pipeline, and report GitLab refusing", function () use (
    $createJobData
) : void {
    $fake = new FakeGitlab();
    $pipelineData = [...$createJobData(1, 3, "running")['pipeline'], 'status' => "canceled"];
    $fake->queueJson($pipelineData);
    $fake->queueJson(['message' => "403 Forbidden"], 403);
    $client = $fake->getClient();

    $pipeline = $client->cancelPipeline(new PipelineReference(3, 903));
    assert($pipeline->getStatus() === CiStatus::CANCELED);
    assert($pipeline->isRetryable() === true && $pipeline->isCancelable() === false);
    assert($fake->getRequest(0)->getUri()->getPath() === "/api/v4/projects/3/pipelines/903/cancel");

    $retryPipeline = function () use ($client) : void { $client->retryPipeline(new PipelineReference(3, 903)); };
    $exception = SmokeTest::assertThrows(ExceptionGitlabRequestFailed::class, $retryPipeline);
    assert($exception->getHttpStatus() === 403);
    assert($fake->getRequest(1)->getUri()->getPath() === "/api/v4/projects/3/pipelines/903/retry");
});

$smoke->run("references refuse IDs that can't be valid", function () : void {
    $createJobReference = function () : void { new JobReference(3, 0); };
    $createPipelineReference = function () : void { new PipelineReference(-1, 5); };
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createJobReference);
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createPipelineReference);
});

$smoke->run("fetchPipelinesOfProjects asks each project for the pipelines updated since the time", function () use (
    $createProjectData,
    $createJobData
) : void {
    $fake = new FakeGitlab();
    $projects = new ProjectCollection(
        Project::createFromApiObject((object) $createProjectData(1)),
        Project::createFromApiObject((object) $createProjectData(2))
    );

    $fake->queueJson([$createJobData(1, 1, "running")['pipeline']]);
    $fake->queueJson([$createJobData(2, 2, "running")['pipeline']]);

    $pipelines = $fake->getClient()->fetchPipelinesOfProjects($projects, gmmktime(9, 30, 0, 11, 27, 2026));

    assert(count($pipelines) === 2);
    assert($pipelines[1]->getReference()->getPipelineId() === 902);
    assert($fake->getRequest(1)->getUri()->getPath() === "/api/v4/projects/2/pipelines");
    $query = $fake->getRequest(0)->getUri()->getQuery();
    assert(str_contains($query, "updated_after=2026-11-27T09%3A30%3A00Z"));
});

$smoke->run("fetchJobsOfPipelines asks each pipeline for its jobs", function () use ($createJobData) : void {
    $fake = new FakeGitlab();
    $fake->queueJson([$createJobData(1, 1, "success"), $createJobData(2, 1, "manual")]);
    $fake->queueJson([]);

    $jobs = $fake->getClient()->fetchJobsOfPipelines(new PipelineReference(1, 901), new PipelineReference(4, 77));

    assert(count($jobs) === 2);
    assert($fake->getRequest(0)->getUri()->getPath() === "/api/v4/projects/1/pipelines/901/jobs");
    assert($fake->getRequest(1)->getUri()->getPath() === "/api/v4/projects/4/pipelines/77/jobs");
});


$createVariableData = function (string $key, string $scope, array $overrides = []) : array {
    return [
        'variable_type' => "env_var",
        'key' => $key,
        'value' => "value-of-{$key}",
        'protected' => false,
        'masked' => false,
        'hidden' => false,
        'raw' => false,
        'environment_scope' => $scope,
        'description' => null,
        ...$overrides,
    ];
};

$smoke->run("fetchProjectVariables reads each variable, and a hidden one's value as null", function () use (
    $createVariableData
) : void {
    $fake = new FakeGitlab();

    $fake->queueJson([
        $createVariableData("DB_PASSWORD", "staging", ['masked' => true, 'description' => "The database's"]),
        $createVariableData("KEY_FILE", "*", ['variable_type' => "file", 'protected' => true, 'raw' => true]),
        $createVariableData("API_TOKEN", "production", ['masked' => true, 'hidden' => true, 'value' => null]),
    ]);

    $variables = $fake->getClient()->fetchProjectVariables(5);
    assert(count($variables) === 3);
    assert($variables[0]->getVisibility() === CiVariableVisibility::MASKED);
    assert($variables[0]->getValue() === "value-of-DB_PASSWORD");
    assert($variables[0]->getDescription() === "The database's");
    assert($variables[1]->getType() === CiVariableType::FILE);
    assert($variables[1]->isProtected() === true && $variables[1]->expandsReferences() === false);
    assert($variables[1]->getDescription() === "");
    assert($variables[2]->getVisibility() === CiVariableVisibility::MASKED_AND_HIDDEN);
    assert($variables[2]->getValue() === null);
    assert($fake->getRequest(0)->getUri()->getPath() === "/api/v4/projects/5/variables");
});

$smoke->run("createProjectVariable sends every setting in the body, and never the value in the URL", function () use (
    $createVariableData
) : void {
    $fake = new FakeGitlab();
    $fake->queueJson($createVariableData("DB_PASSWORD", "production"), 201);

    $settings = new CiVariableSettings(
        "DB_PASSWORD",
        "s3cret-value",
        CiVariableType::FILE,
        "production",
        true,
        CiVariableVisibility::MASKED_AND_HIDDEN,
        false,
        "Production's"
    );

    $fake->getClient()->createProjectVariable(5, $settings);
    $request = $fake->getRequest(0);
    parse_str((string) $request->getBody(), $body);
    assert($request->getMethod() === "POST");
    assert($request->getUri()->getPath() === "/api/v4/projects/5/variables");
    assert(!str_contains((string) $request->getUri(), "s3cret"));
    assert($body['key'] === "DB_PASSWORD" && $body['value'] === "s3cret-value");
    assert($body['variable_type'] === "file" && $body['environment_scope'] === "production");
    assert($body['protected'] === "true" && $body['masked'] === "true" && $body['masked_and_hidden'] === "true");
    assert($body['raw'] === "true" && $body['description'] === "Production's");
});

$smoke->run("updateProjectVariable picks the variable by its scope, and can keep its value", function () use (
    $createVariableData
) : void {
    $fake = new FakeGitlab();
    $fake->queueJson($createVariableData("DB_PASSWORD", "production"));
    $original = new CiVariableReference("DB_PASSWORD", "staging");
    $visible = CiVariableVisibility::VISIBLE;
    $envVar = CiVariableType::ENV_VAR;
    $settings = new CiVariableSettings("DB_PASSWORD", null, $envVar, "production", false, $visible, true, "");
    $fake->getClient()->updateProjectVariable(5, $original, $settings);
    $request = $fake->getRequest(0);
    parse_str((string) $request->getBody(), $body);
    parse_str($request->getUri()->getQuery(), $query);
    assert($request->getMethod() === "PUT");
    assert($request->getUri()->getPath() === "/api/v4/projects/5/variables/DB_PASSWORD");
    assert($query['filter']['environment_scope'] === "staging");
    assert($body['environment_scope'] === "production");
    assert(!array_key_exists('value', $body) && !array_key_exists('masked_and_hidden', $body));

    $renamed = new CiVariableSettings("DB_PASS", null, $envVar, "production", false, $visible, true, "");
    $rename = function () use ($fake, $original, $renamed) : void {
        $fake->getClient()->updateProjectVariable(5, $original, $renamed);
    };

    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $rename);
});

$smoke->run("deleteProjectVariable deletes only the variable with that scope", function () : void {
    $fake = new FakeGitlab();
    $fake->queueRaw(204, "");
    $fake->getClient()->deleteProjectVariable(5, new CiVariableReference("DB_PASSWORD", "staging"));
    parse_str($fake->getRequest(0)->getUri()->getQuery(), $query);
    assert($fake->getRequest(0)->getMethod() === "DELETE");
    assert($query['filter']['environment_scope'] === "staging");
});

$smoke->run("variable settings refuse a bad key or scope, and creating one needs a value", function () : void {
    $visible = CiVariableVisibility::VISIBLE;
    $envVar = CiVariableType::ENV_VAR;
    $createWithSpace = function () use ($visible, $envVar) : void {
        new CiVariableSettings("DB PASSWORD", "x", $envVar, "*", false, $visible, true, "");
    };
    $createWithoutScope = function () use ($visible, $envVar) : void {
        new CiVariableSettings("DB_PASSWORD", "x", $envVar, " ", false, $visible, true, "");
    };
    $createWithoutValue = function () use ($visible, $envVar) : void {
        $settings = new CiVariableSettings("DB_PASSWORD", null, $envVar, "*", false, $visible, true, "");
        (new FakeGitlab())->getClient()->createProjectVariable(5, $settings);
    };

    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createWithSpace);
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createWithoutScope);
    SmokeTest::assertThrows(ExceptionInvalidArgument::class, $createWithoutValue);
});
