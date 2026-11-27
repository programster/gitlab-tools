<?php

/*
 * Which logs the Logs page shows: their levels, a time range, text their message contains, and which page of them.
 * It's read from, and written back to, the page's query string, so a filtered list can be bookmarked or shared.
 */

use Programster\Log\LogLevel;

final readonly class LogFilter
{
    # The longest search allowed, so a query can't be made needlessly expensive.
    private const int MAX_SEARCH_LENGTH = 500;

    private LogLevelCollection $m_levels;
    private ?float $m_after;
    private ?float $m_before;
    private string $m_search;
    private int $m_page;
    private LogsPerPageEnum $m_perPage;


    /**
     * The time range's ends are nullable, as null (no limit) means something different from any time.
     * @param LogLevelCollection $levels - the levels to show, or an empty collection for every level.
     * @param float|null $after - only show logs from this UTC Unix timestamp onwards, or null for no limit.
     * @param float|null $before - only show logs up to this UTC Unix timestamp, or null for no limit.
     * @param string $search - only show logs whose message contains this, ignoring case, or "" for any message.
     * @param int $page - which page of the logs to show, from 1.
     * @param LogsPerPageEnum $perPage - how many logs to show on each page.
     * @throws ExceptionInvalidRequest - if the page isn't at least 1, or the search is too long.
     */
    public function __construct(
        LogLevelCollection $levels,
        ?float $after,
        ?float $before,
        string $search,
        int $page,
        LogsPerPageEnum $perPage
    )
    {
        if ($page < 1)
        {
            throw new ExceptionInvalidRequest("The page must be at least 1.", ErrorCodeEnum::INVALID_LOG_FILTER);
        }

        if (mb_strlen($search) > self::MAX_SEARCH_LENGTH)
        {
            $message = "The search can be at most " . self::MAX_SEARCH_LENGTH . " characters long.";
            throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_LOG_FILTER);
        }

        $this->m_levels = $levels;
        $this->m_after = $after;
        $this->m_before = $before;
        $this->m_search = $search;
        $this->m_page = $page;
        $this->m_perPage = $perPage;
    }


    /**
     * Read the filter from the Logs page's query string. Anything left out isn't filtered on.
     *
     * @param array<mixed> $queryParams - the query string's parameters: levels[], after and before (datetime-local
     * values, in UK time), search, page and per_page.
     *
     * @return LogFilter
     *
     * @throws ExceptionInvalidRequest - if a parameter isn't valid, saying which.
     */
    public static function createFromQueryParams(array $queryParams) : self
    {
        $levelValues = $queryParams['levels'] ?? [];
        $levels = [];

        foreach (is_array($levelValues) ? $levelValues : [$levelValues] as $levelValue)
        {
            $level = is_string($levelValue) ? LogLevel::tryFrom($levelValue) : null;

            if ($level === null)
            {
                $message = json_encode($levelValue) . " isn't a log level.";
                throw new ExceptionInvalidRequest($message, ErrorCodeEnum::INVALID_LOG_FILTER);
            }

            $levels[$level->value] = $level;
        }

        $after = self::readTime($queryParams['after'] ?? "", false);
        $before = self::readTime($queryParams['before'] ?? "", true);
        $search = is_string($queryParams['search'] ?? null) ? trim($queryParams['search']) : "";
        $pageValue = $queryParams['page'] ?? "1";
        $page = (is_string($pageValue) && ctype_digit($pageValue)) ? (int) $pageValue : 0;
        $perPageValue = $queryParams['per_page'] ?? "";

        $perPage = (is_string($perPageValue) && ctype_digit($perPageValue))
            ? (LogsPerPageEnum::tryFrom((int) $perPageValue) ?? LogsPerPageEnum::DEFAULT)
            : LogsPerPageEnum::DEFAULT;

        return new self(new LogLevelCollection(...array_values($levels)), $after, $before, $search, $page, $perPage);
    }


    /**
     * Get the same filter, on another page.
     * @throws ExceptionInvalidRequest - if the page isn't at least 1.
     */
    public function withPage(int $page) : self
    {
        return new self($this->m_levels, $this->m_after, $this->m_before, $this->m_search, $page, $this->m_perPage);
    }


    /**
     * Write the filter as query string parameters, leaving out the ones that aren't filtered on, e.g. for a link to
     * another page of the same logs.
     *
     * @return array<string, string|array<int, string>>
     */
    public function toQueryParams() : array
    {
        $params = [];

        if (count($this->m_levels) > 0)
        {
            $params['levels'] = $this->m_levels->map(self::getLevelValue(...));
        }

        if ($this->m_after !== null)
        {
            $params['after'] = TimeDisplay::formatForInput($this->m_after);
        }

        if ($this->m_before !== null)
        {
            $params['before'] = TimeDisplay::formatForInput($this->m_before);
        }

        if ($this->m_search !== "")
        {
            $params['search'] = $this->m_search;
        }

        if ($this->m_perPage !== LogsPerPageEnum::DEFAULT)
        {
            $params['per_page'] = (string) $this->m_perPage->value;
        }

        if ($this->m_page > 1)
        {
            $params['page'] = (string) $this->m_page;
        }

        return $params;
    }


    /**
     * Whether a level is one of those being shown. With no levels chosen, every level is shown.
     */
    public function isLevelSelected(LogLevel $level) : bool
    {
        return (count($this->m_levels) === 0 || $this->m_levels->contains($level));
    }


    /**
     * Read a datetime-local value from the query string. An end time includes the whole minute it names, so "up to
     * 10:47" includes 10:47:30.
     *
     * @throws ExceptionInvalidRequest - if it isn't a date and time.
     */
    private static function readTime(mixed $value, bool $isEnd) : ?float
    {
        $time = null;

        if (is_string($value) && trim($value) !== "")
        {
            $time = TimeDisplay::parseInput(trim($value));

            if ($isEnd)
            {
                $time += (strlen(trim($value)) === strlen("2026-01-01T00:00")) ? 59.9999 : 0.9999;
            }
        }

        return $time;
    }


    private static function getLevelValue(LogLevel $level) : string
    {
        return $level->value;
    }


    # Accessors
    public function getLevels() : LogLevelCollection { return $this->m_levels; }
    public function getAfter() : ?float { return $this->m_after; }
    public function getBefore() : ?float { return $this->m_before; }
    public function getSearch() : string { return $this->m_search; }
    public function getPage() : int { return $this->m_page; }
    public function getPerPage() : LogsPerPageEnum { return $this->m_perPage; }
}
