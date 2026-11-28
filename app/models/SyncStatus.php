<?php

/*
 * How one kind of sync from GitLab is getting on, from its row in the sync_status table: whether it's running, and
 * how far through it is, when it last finished and last worked, what went wrong the last time, if anything, and when
 * its page was last looked at. Every time is a UTC Unix timestamp.
 */

final readonly class SyncStatus
{
    private SyncKind $m_kind;
    private ?int $m_runningSince;
    private ?int $m_numDone;
    private ?int $m_numTotal;
    private ?int $m_lastFinishedAt;
    private ?int $m_lastSucceededAt;
    private ?int $m_syncedFrom;
    private ?string $m_error;
    private ?int $m_viewedAt;


    /**
     * @param SyncKind $kind - what's synced.
     *
     * @param int|null $runningSince - when the sync that's running started, or null if none is.
     *
     * @param int|null $numDone - how many of the things it works through it's done (e.g. projects), or null if it
     * isn't running, or doesn't say.
     *
     * @param int|null $numTotal - how many things it has to work through, or null if it isn't running, or doesn't say.
     *
     * @param int|null $lastFinishedAt - when the last sync finished, whether it worked or not, or null if none has.
     *
     * @param int|null $lastSucceededAt - when the last sync that worked finished, or null if none has.
     *
     * @param int|null $syncedFrom - when the last sync that worked started, as everything that changed before then is
     * in the cache, or null if none has.
     *
     * @param string|null $error - what went wrong in the last sync, or null if it worked (or none has finished).
     *
     * @param int|null $viewedAt - when its page last asked for what's in the cache, or null if it never has.
     */
    public function __construct(
        SyncKind $kind,
        ?int $runningSince,
        ?int $numDone,
        ?int $numTotal,
        ?int $lastFinishedAt,
        ?int $lastSucceededAt,
        ?int $syncedFrom,
        ?string $error,
        ?int $viewedAt
    )
    {
        $this->m_kind = $kind;
        $this->m_runningSince = $runningSince;
        $this->m_numDone = $numDone;
        $this->m_numTotal = $numTotal;
        $this->m_lastFinishedAt = $lastFinishedAt;
        $this->m_lastSucceededAt = $lastSucceededAt;
        $this->m_syncedFrom = $syncedFrom;
        $this->m_error = $error;
        $this->m_viewedAt = $viewedAt;
    }


    /**
     * Create the status of a kind of sync that has never run, e.g. before the first, or after the cache was emptied.
     */
    public static function createNeverRun(SyncKind $kind) : self
    {
        return new self($kind, null, null, null, null, null, null, null, null);
    }


    /**
     * Create a status from its row in the sync_status table.
     * @param array<int|string, string|null> $row
     */
    public static function createFromDatabaseRow(array $row) : self
    {
        $readInt = function (string $column) use ($row) : ?int {
            return (($row[$column] ?? null) === null) ? null : (int) $row[$column];
        };

        return new self(
            SyncKind::from((string) $row['kind']),
            $readInt('running_since'),
            $readInt('num_done'),
            $readInt('num_total'),
            $readInt('last_finished_at'),
            $readInt('last_succeeded_at'),
            $readInt('synced_from'),
            $row['error'] ?? null,
            $readInt('viewed_at')
        );
    }


    /**
     * Describe it for a page's script, which says whether it's up to date.
     * @return array<string, int|string|bool|null>
     */
    public function toApiData() : array
    {
        return [
            'is_running' => $this->isRunning(),
            'num_done' => $this->m_numDone,
            'num_total' => $this->m_numTotal,
            'last_finished_at' => $this->m_lastFinishedAt,
            'last_succeeded_at' => $this->m_lastSucceededAt,
            'error' => $this->m_error,
        ];
    }


    public function isRunning() : bool
    {
        return ($this->m_runningSince !== null);
    }


    # Accessors
    public function getKind() : SyncKind { return $this->m_kind; }
    public function getRunningSince() : ?int { return $this->m_runningSince; }
    public function getNumDone() : ?int { return $this->m_numDone; }
    public function getNumTotal() : ?int { return $this->m_numTotal; }
    public function getLastFinishedAt() : ?int { return $this->m_lastFinishedAt; }
    public function getLastSucceededAt() : ?int { return $this->m_lastSucceededAt; }
    public function getSyncedFrom() : ?int { return $this->m_syncedFrom; }
    public function getError() : ?string { return $this->m_error; }
    public function getViewedAt() : ?int { return $this->m_viewedAt; }
}
