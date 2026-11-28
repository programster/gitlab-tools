<?php

/*
 * The projects' pages, their issues' CSV export, and the project exports: asking GitLab for one, queueing several (see
 * ExportRequester), and receiving them (see ExportWebhook). The saved exports are on the Exports page
 * (ExportController).
 */

use Programster\CoreLibs\CsvLib;
use Programster\GitlabSdk\Enums\IssueStateFilter;
use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\GitlabSdk\Models\Project;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;

final class ProjectController extends AbstractSlimController
{
    # Excel needs this at the start of a CSV to read it as UTF-8.
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";

    # The most projects one request may queue exports of.
    private const int MAX_PROJECTS_PER_EXPORT = 1000;

    # The columns of the issues CSV, before a column for each label.
    private const array ISSUE_CSV_COLUMNS = [
        "Issue ID",
        "Title",
        "Description",
        "Web URL",
        "State",
        "Time Spent (seconds)",
        "Time Estimate (seconds)",
        "Time Spent (human)",
        "Time Estimate (human)",
        "Assignee",
    ];


    public static function registerWebRoutes(App $app) : void
    {
        $handleProjectsPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new ProjectController($request, $response, []);
            return $controller->handleProjectsPage();
        };

        $handleProjectPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new ProjectController($request, $response, $args);
            return $controller->handleProjectPage($controller->getIntArg('projectId'));
        };

        $handleIssuesCsv = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new ProjectController($request, $response, $args);
            return $controller->handleIssuesCsv($controller->getIntArg('projectId'));
        };

        $app->get('/projects', $handleProjectsPage);

        $app->get('/projects/{projectId:[0-9]+}', $handleProjectPage);

        # Download a CSV of a project's open issues, e.g. to work with in a spreadsheet.
        $app->get('/projects/{projectId:[0-9]+}/issues/export', $handleIssuesCsv);
    }


    public static function registerApiRoutes(App $app) : void
    {
        $handleExportUpload = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new ProjectController($request, $response, $args);
            return $controller->handleExportUpload($controller->getIntArg('projectId'));
        };

        $handleExport = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new ProjectController($request, $response, $args);
            return $controller->handleExport($controller->getIntArg('projectId'));
        };

        $handleExportSelected = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new ProjectController($request, $response, []);
            return $controller->handleExportSelected();
        };

        # Ask GitLab to export a project, and upload the export here. Sent as JSON, with an empty object as the body,
        # as it changes things, so a link (or anything else that follows links) can never set it off.
        $app->post('/api/projects/{projectId:[0-9]+}/export', $handleExport);

        # Queue exports of the projects selected on the Projects page, which the exports worker asks GitLab for, one
        # at a time. Sent as JSON: { "project_ids": [1, 2, 3] }. There's deliberately no way to export every project
        # without choosing them.
        $app->post('/api/projects/export', $handleExportSelected);

        # GitLab uploading a project's export, which it was asked for by the endpoint above.
        $app->put('/api/webhooks/project-export/{projectId:[0-9]+}', $handleExportUpload);
    }


    /**
     * @throws ExceptionGitlab - if GitLab can't be asked for the projects.
     */
    private function handleProjectsPage() : ResponseInterface
    {
        $projects = SiteSpecific::getGitlabClient()->fetchProjects();
        $exportDestination = ExportWebhook::describeDestination(SiteSpecific::getSettings());
        $projectsPage = new ViewProjectsPage($projects, $exportDestination, ExportRequester::INTERVAL_SECONDS);
        $page = new ViewTemplateHtmlShell($projectsPage, "Projects", "/projects");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * @throws ExceptionGitlab - if GitLab can't be asked for the project, its issues or its progress logs.
     */
    private function handleProjectPage(int $projectId) : ResponseInterface
    {
        $gitlab = SiteSpecific::getGitlabClient();
        $project = $gitlab->fetchProject($projectId);
        $openIssues = $gitlab->fetchProjectIssues($projectId, IssueStateFilter::OPENED);
        $progressLogs = ProgressLogTable::getInstance()->loadForProject($projectId);
        $exportDestination = ExportWebhook::describeDestination(SiteSpecific::getSettings());
        $projectPage = new ViewProjectPage($project, $openIssues, $progressLogs, $exportDestination);
        $page = new ViewTemplateHtmlShell($projectPage, $project->getName(), "/projects/{$projectId}");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * Ask GitLab to export a project, and upload the export here once it's ready.
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionInvalidRequest - if GitLab couldn't upload the export to this site's address (e.g. localhost).
     * @throws ExceptionGitlab - if GitLab can't be asked for the project, or refuses to export it.
     */
    private function handleExport(int $projectId) : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $settings = SiteSpecific::getSettings();
        ExportWebhook::assertGitlabCanUpload($settings);
        $gitlab = SiteSpecific::getGitlabClient();
        $project = $gitlab->fetchProject($projectId);
        $gitlab->requestProjectExport($projectId, ExportWebhook::createUploadUrl($settings, $projectId));

        $message =
            "GitLab is exporting {$project->getNameWithNamespace()}, and will upload it here when it's ready, "
            . "usually within a few minutes. It'll then be on the Exports page.";

        SiteSpecific::getLogger()->info("Requested an export of {$project->getPathWithNamespace()}", [
            'project_id' => $projectId,
        ]);

        return SlimLib::createJsonResponse($this->m_response, ['message' => $message]);
    }


    /**
     * Queue exports of the projects selected on the Projects page, for the exports worker to ask GitLab for, spaced
     * out to stay within GitLab's rate limit.
     *
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     *
     * @throws ExceptionInvalidRequest - if it doesn't list the projects properly, or GitLab couldn't upload the
     * exports to this site's address (e.g. localhost).
     */
    private function handleExportSelected() : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        ExportWebhook::assertGitlabCanUpload(SiteSpecific::getSettings());
        $projectIds = $this->readProjectIds();
        $numQueued = (new ExportRequester(SiteSpecific::getTaskQueue()))->requestExports(...$projectIds);
        $numAlreadyQueued = count($projectIds) - $numQueued;
        $minutes = (int) ceil($numQueued * ExportRequester::INTERVAL_SECONDS / 60);
        $exportsText = ($numQueued === 1) ? "1 export" : "{$numQueued} exports";

        $message =
            "Queued {$exportsText}. GitLab is asked for one every " . ExportRequester::INTERVAL_SECONDS . " seconds, "
            . "so asking for them all takes about {$minutes} " . (($minutes === 1) ? "minute" : "minutes")
            . ", and they appear on the Exports page as GitLab uploads them.";

        if ($numAlreadyQueued > 0)
        {
            $message .= " {$numAlreadyQueued} of the projects were already queued.";
        }

        $logContext = ['project_ids' => $projectIds, 'num_queued' => $numQueued];
        SiteSpecific::getLogger()->info("Queued {$exportsText}.", $logContext);
        return SlimLib::createJsonResponse($this->m_response, ['message' => $message, 'num_queued' => $numQueued]);
    }


    /**
     * Read the projects to export from the request's JSON body.
     * @return list<int>
     * @throws ExceptionInvalidRequest - if it isn't a list of between 1 and MAX_PROJECTS_PER_EXPORT project IDs.
     */
    private function readProjectIds() : array
    {
        $given = $this->readJsonBody()['project_ids'] ?? null;
        $projectIds = [];

        foreach (is_array($given) ? $given : [] as $projectId)
        {
            if (is_int($projectId) && $projectId > 0)
            {
                $projectIds[] = $projectId;
            }
        }

        if (!is_array($given) || !array_is_list($given) || count($given) === 0 || count($projectIds) !== count($given))
        {
            $message = "The request must list the projects to export, as their IDs, in \"project_ids\".";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_PROJECT_IDS);
        }

        if (count($projectIds) > self::MAX_PROJECTS_PER_EXPORT)
        {
            $message = "Only " . self::MAX_PROJECTS_PER_EXPORT . " projects can be exported per request.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_PROJECT_IDS);
        }

        return $projectIds;
    }


    /**
     * Send a CSV of a project's open issues, with a column for each label, set to 1 for the issues that have it.
     * @throws ExceptionGitlab - if GitLab can't be asked for the issues.
     */
    private function handleIssuesCsv(int $projectId) : ResponseInterface
    {
        $issues = SiteSpecific::getGitlabClient()->fetchProjectIssues($projectId, IssueStateFilter::OPENED);
        $allLabels = [];

        foreach ($issues as $issue)
        {
            foreach ($issue->getLabels() as $label)
            {
                $allLabels[$label] = 0;
            }
        }

        $rows = [];

        foreach ($issues as $issue)
        {
            $timeStats = $issue->getTimeStats();
            $issueLabels = array_fill_keys($issue->getLabels(), 1);

            $values = [
                $issue->getId(),
                $issue->getTitle(),
                $issue->getDescription(),
                $issue->getWebUrl(),
                $issue->getState()->value,
                $timeStats->getTotalTimeSpent(),
                $timeStats->getTimeEstimate(),
                $timeStats->getHumanTotalTimeSpent(),
                $timeStats->getHumanTimeEstimate(),
                $issue->getAssigneeName(),
            ];

            $row = array_combine(self::ISSUE_CSV_COLUMNS, $values);

            # The labels' columns are added after the others, in the same order on every row.
            $rows[] = array_merge($row, array_replace($allLabels, $issueLabels));
        }

        $csv = self::createCsv($rows);
        $this->m_response->getBody()->write($csv);

        return $this->m_response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', "attachment; filename=\"project-{$projectId}-open-issues.csv\"")
            ->withHeader('Cache-Control', 'no-store');
    }


    /**
     * Handle GitLab uploading a project's export, which is only accepted with the signature from the address this
     * site gave GitLab, while it hasn't expired, as anyone who can reach the site could otherwise upload any file as
     * an export.
     *
     * @throws ExceptionForbiddenRequest - if the signature or the time it was asked for is missing, wrong or expired.
     */
    private function handleExportUpload(int $projectId) : ResponseInterface
    {
        $queryParams = $this->m_request->getQueryParams();
        $signature = $queryParams['signature'] ?? "";
        $requestedAt = $queryParams['requested_at'] ?? "";

        if (!is_string($signature) || !is_string($requestedAt))
        {
            throw new ExceptionForbiddenRequest("Invalid export signature.", ErrorCodeEnum::INVALID_EXPORT_SIGNATURE);
        }

        $settings = SiteSpecific::getSettings();
        $body = $this->m_request->getBody();
        $export = ExportWebhook::saveExport($settings, $projectId, $requestedAt, $signature, $body);
        $logContext = ['project_id' => $projectId, 'file_name' => $export->getFileName(), 'size' => $export->getSize()];
        $message = "Saved an export of project {$projectId}: {$export->getFileName()}";
        SiteSpecific::getLogger()->info($message, $logContext);
        return SlimLib::createJsonResponse($this->m_response, ['message' => "Export saved."]);
    }


    /**
     * Create the issues CSV, with a byte order mark so Excel reads it as UTF-8.
     *
     * @param array<int, array<string, int|string>> $rows - the rows, each keyed by its columns' names. With none,
     * the CSV just has the header row.
     *
     * @return string
     */
    private static function createCsv(array $rows) : string
    {
        if (count($rows) > 0)
        {
            $temporaryFile = tempnam(sys_get_temp_dir(), 'issues-csv-');

            try
            {
                CsvLib::convertArrayToCsv($temporaryFile, $rows, true);
                $csv = (string) file_get_contents($temporaryFile);
            }
            finally
            {
                unlink($temporaryFile);
            }
        }
        else
        {
            # CsvLib refuses to write a CSV with no rows.
            $csv = self::BYTE_ORDER_MARK . implode(",", self::ISSUE_CSV_COLUMNS) . "\r\n";
        }

        return $csv;
    }
}
