<?php

/*
 * Decides when each kind of sync is due, and asks for it (see SyncRequester). Each worker runs it for its own queue
 * between tasks, so only one process ever schedules each kind.
 *
 * The pipelines sync every few seconds while someone has the Pipelines page open, so it's live, and every few minutes
 * otherwise, so the page shows something recent straight away when it's opened, without GitLab being asked about every
 * project every few seconds all day. Each wait is from when the last sync finished, so a slow GitLab is never asked
 * again before it's answered.
 *
 * The pipelines and registry images are synced for the cached projects, so neither is due until the projects have
 * been synced (e.g. after the cache was emptied for a new GitLab), as there'd be nothing to sync them for.
 */

final readonly class SyncScheduler
{
    private const int PROJECTS_INTERVAL_SECONDS = 600;
    private const int PIPELINES_INTERVAL_SECONDS_WHILE_VIEWED = 3;
    private const int PIPELINES_INTERVAL_SECONDS = 300;
    private const int REGISTRY_INTERVAL_SECONDS = 3600;

    # How long after the Pipelines page last asked for the pipelines it still counts as open. It asks every few
    # seconds while it's open, and stops while its tab is hidden.
    private const int VIEWED_WITHIN_SECONDS = 30;

    private SyncRequester $m_requester;
    private SyncStatusRepository $m_statuses;


    public function __construct(SyncRequester $requester, SyncStatusRepository $statuses)
    {
        $this->m_requester = $requester;
        $this->m_statuses = $statuses;
    }


    /**
     * Ask for each sync in a queue that's due, unless the site hasn't been set up yet, so there's nothing to sync from.
     */
    public function requestDueSyncs(WorkerQueue $queue, int $now) : void
    {
        try
        {
            SettingsTable::getInstance()->loadSettings();
            $isConfigured = true;
        }
        catch (ExceptionNotConfigured)
        {
            $isConfigured = false;
        }

        foreach (SyncKind::cases() as $kind)
        {
            if ($isConfigured && $kind->getQueue() === $queue && $this->isDue($kind, $now))
            {
                $this->m_requester->requestSync($kind, SyncPriority::SCHEDULED);
            }
        }
    }


    private function isDue(SyncKind $kind, int $now) : bool
    {
        $status = $this->m_statuses->load($kind);
        $lastFinishedAt = $status->getLastFinishedAt();

        $hasProjects = (
               $kind === SyncKind::PROJECTS
            || $this->m_statuses->load(SyncKind::PROJECTS)->getLastSucceededAt() !== null
        );

        return (
               $hasProjects
            && !$status->isRunning()
            && ($lastFinishedAt === null || $now - $lastFinishedAt >= $this->getInterval($status, $now))
        );
    }


    /**
     * How long to wait after a sync finishes before the next.
     */
    private function getInterval(SyncStatus $status, int $now) : int
    {
        $viewedAt = $status->getViewedAt();
        $isViewed = ($viewedAt !== null && $now - $viewedAt <= self::VIEWED_WITHIN_SECONDS);

        $pipelinesInterval = $isViewed
            ? self::PIPELINES_INTERVAL_SECONDS_WHILE_VIEWED
            : self::PIPELINES_INTERVAL_SECONDS;

        return match ($status->getKind()) {
            SyncKind::PROJECTS => self::PROJECTS_INTERVAL_SECONDS,
            SyncKind::PIPELINES => $pipelinesInterval,
            SyncKind::REGISTRY => self::REGISTRY_INTERVAL_SECONDS,
        };
    }
}
