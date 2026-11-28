<?php

/*
 * Asks GitLab to export a project that was queued for export (see ExportRequester), which GitLab then uploads to this
 * site when it's ready. If GitLab refuses for being asked too often (its rate limit), the export is queued again for a
 * minute later. Any other failure is logged, and the export isn't retried, as asking again wouldn't help (e.g. the
 * project has been deleted, or the token can't export it).
 */

use Programster\GitlabSdk\Exceptions\ExceptionGitlab;
use Programster\GitlabSdk\Exceptions\ExceptionGitlabRequestFailed;
use Programster\PgsqlTaskQueue\Task;
use Programster\PgsqlTaskQueue\TaskHandlerInterface;
use Programster\PgsqlTaskQueue\TaskQueue;

final readonly class ExportProjectHandler implements TaskHandlerInterface
{
    # How long to wait before asking again, after GitLab's rate limit refused an export.
    private const int RATE_LIMITED_RETRY_SECONDS = 60;

    private TaskQueue $m_queue;


    /**
     * @param TaskQueue $queue - the queue the worker takes the tasks from, to queue an export again.
     */
    public function __construct(TaskQueue $queue)
    {
        $this->m_queue = $queue;
    }


    public function getType() : string
    {
        return ExportRequester::TASK_TYPE;
    }


    /**
     * Ask GitLab for the export, unless the site isn't set up, or its address is one GitLab couldn't upload to.
     */
    public function handle(Task $task) : void
    {
        $projectId = $task->getData()['project_id'] ?? null;
        $logger = SiteSpecific::getLogger();

        try
        {
            if (!is_int($projectId))
            {
                throw new UnexpectedValueException("The export task has no project ID.");
            }

            $settings = SettingsTable::getInstance()->loadSettings();
            ExportWebhook::assertGitlabCanUpload($settings);
            $gitlab = $settings->getGitlabConnection()->createGitlabClient();
            $gitlab->requestProjectExport($projectId, ExportWebhook::createUploadUrl($settings, $projectId));
            $projectPath = GitlabCache::create()->findProjectPath($projectId);
            $projectName = ($projectPath === "") ? "project {$projectId}" : $projectPath;
            $logger->info("Requested an export of {$projectName}", ['project_id' => $projectId]);
        }
        catch (ExceptionGitlabRequestFailed $exception)
        {
            if ($exception->getHttpStatus() === 429)
            {
                (new ExportRequester($this->m_queue))->requestAgainLater($projectId, self::RATE_LIMITED_RETRY_SECONDS);
                $logContext = ['project_id' => $projectId];
                $logger->notice("GitLab's rate limit delayed project {$projectId}'s export by a minute.", $logContext);
            }
            else
            {
                $logContext = ['project_id' => $projectId, 'exception' => $exception];
                $logger->warning("Couldn't ask GitLab to export project {$projectId}.", $logContext);
            }
        }
        catch (ExceptionGitlab | ExceptionInvalidRequest | ExceptionNotConfigured $exception)
        {
            $logContext = ['project_id' => $projectId, 'exception' => $exception];
            $message = "Couldn't ask GitLab to export project {$projectId}: {$exception->getMessage()}";
            $logger->warning($message, $logContext);
        }
    }
}
