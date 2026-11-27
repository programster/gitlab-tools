<?php

/*
 * The projects' pages, their issues' CSV export, and the project exports: asking GitLab for them, and receiving them.
 */

use Programster\CoreLibs\CsvLib;
use Programster\GitlabSdk\Collections\ProjectCollection;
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

        $handleExportAll = function (ServerRequestInterface $request, ResponseInterface $response) : ResponseInterface {
            $controller = new ProjectController($request, $response, []);
            return $controller->handleExportAll();
        };

        $handleProjectPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new ProjectController($request, $response, $args);
            return $controller->handleProjectPage($controller->getIntArg('projectId'));
        };

        $handleExport = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new ProjectController($request, $response, $args);
            return $controller->handleExport($controller->getIntArg('projectId'));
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

        # Ask GitLab to export every project, and upload the exports here.
        $app->get('/projects/export-all', $handleExportAll);

        $app->get('/projects/{projectId:[0-9]+}', $handleProjectPage);

        # Ask GitLab to export one project, and upload the export here.
        $app->get('/projects/{projectId:[0-9]+}/export', $handleExport);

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

        # GitLab uploading a project's export, which it was asked for by /projects/{projectId}/export.
        $app->put('/api/webhooks/project-export/{projectId:[0-9]+}', $handleExportUpload);
    }


    /**
     * @throws ExceptionGitlab - if GitLab can't be asked for the projects.
     */
    private function handleProjectsPage() : ResponseInterface
    {
        $projects = SiteSpecific::getGitlabClient()->fetchProjects();
        $page = new ViewTemplateHtmlShell(new ViewProjectsPage($projects), "Projects", "/projects");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * @throws ExceptionGitlab - if GitLab can't be asked for the projects.
     */
    private function handleExportAll() : ResponseInterface
    {
        $projects = SiteSpecific::getGitlabClient()->fetchProjects();
        return $this->requestExports("/projects/export-all", ...$projects);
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
        $projectPage = new ViewProjectPage($project, $openIssues, $progressLogs);
        $page = new ViewTemplateHtmlShell($projectPage, $project->getName(), "/projects/{$projectId}");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * @throws ExceptionGitlab - if GitLab can't be asked for the project.
     */
    private function handleExport(int $projectId) : ResponseInterface
    {
        $project = SiteSpecific::getGitlabClient()->fetchProject($projectId);
        return $this->requestExports("/projects/{$projectId}/export", $project);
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
     * site gave GitLab, as anyone who can reach the site could otherwise upload any file as an export.
     *
     * @throws ExceptionForbiddenRequest - if the signature is missing or wrong.
     */
    private function handleExportUpload(int $projectId) : ResponseInterface
    {
        $signature = $this->m_request->getQueryParams()['signature'] ?? "";

        if (!is_string($signature))
        {
            throw new ExceptionForbiddenRequest("Invalid export signature.", ErrorCodeEnum::INVALID_EXPORT_SIGNATURE);
        }

        $settings = SiteSpecific::getSettings();
        ExportWebhook::saveExport($settings, $projectId, $signature, $this->m_request->getBody());
        SiteSpecific::getLogger()->info("Saved project {$projectId}'s export.", ['project_id' => $projectId]);
        return SlimLib::createJsonResponse($this->m_response, ['message' => "Export saved."]);
    }


    /**
     * Ask GitLab to export projects, and show which it accepted and refused. One being refused (e.g. as GitLab rate
     * limits exports) doesn't stop the others from being requested.
     */
    private function requestExports(string $currentPath, Project ...$projects) : ResponseInterface
    {
        $gitlab = SiteSpecific::getGitlabClient();
        $settings = SiteSpecific::getSettings();
        $requested = [];
        $failures = [];

        foreach ($projects as $project)
        {
            try
            {
                $uploadUrl = ExportWebhook::createUploadUrl($settings, $project->getId());
                $gitlab->requestProjectExport($project->getId(), $uploadUrl);
                $requested[] = $project;
            }
            catch (ExceptionGitlab $exception)
            {
                $failures[] = new ProjectExportFailure($project, $exception->getMessage());
                $context = ['project_id' => $project->getId(), 'exception' => $exception];
                $message = "GitLab refused to export {$project->getPathWithNamespace()}";
                SiteSpecific::getLogger()->warning($message, $context);
            }
        }

        $logContext = ['num_requested' => count($requested), 'num_refused' => count($failures)];
        SiteSpecific::getLogger()->info("Requested project exports.", $logContext);

        $exportsPage = new ViewExportsRequestedPage(
            new ProjectCollection(...$requested),
            new ProjectExportFailureCollection(...$failures)
        );

        $page = new ViewTemplateHtmlShell($exportsPage, "Exports requested", $currentPath);
        return SlimLib::createHtmlResponse($this->m_response, $page);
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
