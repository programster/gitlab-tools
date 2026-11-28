<?php

/*
 * The Exports page, which lists the project exports GitLab has uploaded (and those still queued to be asked for), and
 * the endpoints its script uses to list them and delete the selected ones, and to download one.
 *
 * Each export is a complete copy of its project, so, as for everything else here, downloading one needs signing in.
 */

use Programster\GitlabSdk\Models\Project;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Stream;

final class ExportController extends AbstractSlimController
{
    # The most exports one delete request may ask for.
    private const int MAX_EXPORTS_PER_DELETE = 1000;


    public static function registerWebRoutes(App $app) : void
    {
        $handleExportsPage = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new ExportController($request, $response, []);
            return $controller->handleExportsPage();
        };

        $handleDownload = function (
            ServerRequestInterface $request,
            ResponseInterface $response,
            array $args
        ) : ResponseInterface {
            $controller = new ExportController($request, $response, $args);
            return $controller->handleDownload($controller->getStringArg('fileName'));
        };

        $app->get('/exports', $handleExportsPage);

        # Download an export, by its file name (which is checked to be an export's, so nothing else can be read).
        $app->get('/exports/download/{fileName}', $handleDownload);
    }


    public static function registerApiRoutes(App $app) : void
    {
        $handleListExports = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new ExportController($request, $response, []);
            return $controller->handleListExports();
        };

        $handleDeleteExports = function (
            ServerRequestInterface $request,
            ResponseInterface $response
        ) : ResponseInterface {
            $controller = new ExportController($request, $response, []);
            return $controller->handleDeleteExports();
        };

        # The saved exports, newest first, and the exports still queued to be asked for.
        $app->get('/api/exports', $handleListExports);

        # Delete exports, sent as JSON: { "file_names": ["programster-gitlab-tools.12.2026-11-28T140509Z.tar.gz"] }.
        $app->post('/api/exports/delete', $handleDeleteExports);
    }


    private function handleExportsPage() : ResponseInterface
    {
        $page = new ViewTemplateHtmlShell(new ViewExportsPage(), "Exports", "/exports");
        return SlimLib::createHtmlResponse($this->m_response, $page);
    }


    /**
     * List the saved exports, newest first, and those queued to be asked for, soonest first, each with its project's
     * name (if the project is cached).
     */
    private function handleListExports() : ResponseInterface
    {
        $exports = ExportStore::create()->listExports();
        $queued = (new ExportRequester(SiteSpecific::getTaskQueue()))->loadQueued();
        $getExportProjectId = function (ExportFile $export) : int { return $export->getProjectId(); };
        $getQueuedProjectId = function (QueuedExport $export) : int { return $export->getProjectId(); };
        $projectIds = [...$exports->map($getExportProjectId), ...$queued->map($getQueuedProjectId)];
        $projectsById = [];

        foreach (GitlabCache::create()->loadProjectsUsingIds(...$projectIds) as $project)
        {
            $projectsById[$project->getId()] = $project;
        }

        $exportsData = [];
        $queuedData = [];

        foreach ($exports as $export)
        {
            $projectId = $export->getProjectId();

            $exportsData[] = [
                'file_name' => $export->getFileName(),
                'project' => self::createProjectData($projectId, $projectsById[$projectId] ?? null),
                'saved_at' => $export->getSavedAt(),
                'size' => $export->getSize(),
                'download_url' => "/exports/download/" . rawurlencode($export->getFileName()),
            ];
        }

        foreach ($queued as $queuedExport)
        {
            $projectId = $queuedExport->getProjectId();

            $queuedData[] = [
                'project' => self::createProjectData($projectId, $projectsById[$projectId] ?? null),
                'available_at' => $queuedExport->getAvailableAt(),
            ];
        }

        $responseData = ['checked_at' => time(), 'exports' => $exportsData, 'queued' => $queuedData];
        return SlimLib::createJsonResponse($this->m_response, $responseData);
    }


    /**
     * Delete exports, reporting the result of each. Each deletion is logged.
     * @throws ExceptionForbiddenRequest - if the request isn't JSON from this site's own pages.
     * @throws ExceptionInvalidRequest - if the request doesn't list the exports properly, so none are deleted.
     */
    private function handleDeleteExports() : ResponseInterface
    {
        RequestGuard::assertSameOriginJson($this->m_request);
        $fileNames = $this->readFileNames();
        $store = ExportStore::create();
        $logger = SiteSpecific::getLogger();
        $results = [];

        foreach ($fileNames as $fileName)
        {
            $wasThere = $store->delete($fileName);
            $message = $wasThere ? "Deleted." : "It had already been deleted.";

            if ($wasThere)
            {
                $logger->info("Deleted the export {$fileName}", ['file_name' => $fileName]);
            }

            $results[] = ['file_name' => $fileName, 'deleted' => true, 'message' => $message];
        }

        return SlimLib::createJsonResponse($this->m_response, ['results' => $results]);
    }


    /**
     * Send an export, as a download.
     * @throws HttpNotFoundException - if there's no such export, or the name isn't an export's.
     */
    private function handleDownload(string $fileName) : ResponseInterface
    {
        $store = ExportStore::create();

        try
        {
            $export = $store->load($fileName);
            $handle = fopen($store->getPath($fileName), 'rb');
        }
        catch (ExceptionInvalidRequest | ExceptionNoSuchExport)
        {
            throw new HttpNotFoundException($this->m_request);
        }

        if ($handle === false)
        {
            throw new HttpNotFoundException($this->m_request);
        }

        # A big export can take longer to send than a request is usually allowed.
        set_time_limit(0);

        return $this->m_response
            ->withBody(new Stream($handle))
            ->withHeader('Content-Type', 'application/gzip')
            ->withHeader('Content-Length', (string) $export->getSize())
            ->withHeader('Content-Disposition', "attachment; filename=\"{$export->getFileName()}\"")
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }


    /**
     * Read the exports to delete from the request's JSON body, checking every name before any is deleted.
     * @return list<string>
     * @throws ExceptionInvalidRequest - if it isn't a list of between 1 and MAX_EXPORTS_PER_DELETE exports' names.
     */
    private function readFileNames() : array
    {
        $fileNames = $this->readJsonBody()['file_names'] ?? null;

        if (!is_array($fileNames) || !array_is_list($fileNames) || count($fileNames) === 0)
        {
            $message = "The request must list the exports to delete, by their names, in \"file_names\".";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_EXPORT_FILES);
        }

        if (count($fileNames) > self::MAX_EXPORTS_PER_DELETE)
        {
            $message = "Only " . self::MAX_EXPORTS_PER_DELETE . " exports can be deleted per request.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_EXPORT_FILES);
        }

        $checkedNames = [];

        foreach ($fileNames as $fileName)
        {
            if (!is_string($fileName))
            {
                $message = "Each export must be named by a string.";
                throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_EXPORT_FILES);
            }

            ExportFile::assertValidFileName($fileName);
            $checkedNames[] = $fileName;
        }

        return $checkedNames;
    }


    /**
     * Describe an export's project, by its name and page in GitLab if it's cached, or just its ID if it isn't (e.g. it
     * has been deleted since).
     *
     * @return array{id: int, name: string, web_url: string|null}
     */
    private static function createProjectData(int $projectId, ?Project $project) : array
    {
        return [
            'id' => $projectId,
            'name' => ($project === null) ? "Project {$projectId}" : $project->getNameWithNamespace(),
            'web_url' => $project?->getWebUrl(),
        ];
    }
}
