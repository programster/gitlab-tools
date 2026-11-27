<?php

/*
 * How long an issue was estimated to take, and how long has been spent on it.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class TimeStats
{
    private int $m_timeEstimate;
    private int $m_totalTimeSpent;
    private string $m_humanTimeEstimate;
    private string $m_humanTotalTimeSpent;


    /**
     * @param int $timeEstimate - the estimate, in seconds (0 if there isn't one).
     * @param int $totalTimeSpent - the time spent, in seconds.
     * @param string $humanTimeEstimate - the estimate in GitLab's readable form, e.g. "3h 30m", or "" if none.
     * @param string $humanTotalTimeSpent - the time spent in GitLab's readable form, or "" if none has been.
     */
    public function __construct(
        int $timeEstimate,
        int $totalTimeSpent,
        string $humanTimeEstimate,
        string $humanTotalTimeSpent
    )
    {
        $this->m_timeEstimate = $timeEstimate;
        $this->m_totalTimeSpent = $totalTimeSpent;
        $this->m_humanTimeEstimate = $humanTimeEstimate;
        $this->m_humanTotalTimeSpent = $humanTotalTimeSpent;
    }


    /**
     * Create the stats from an issue's time_stats object in GitLab's API responses.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        return new self(
            ApiObjectReader::readNullableInt($data, 'time_estimate') ?? 0,
            ApiObjectReader::readNullableInt($data, 'total_time_spent') ?? 0,
            ApiObjectReader::readStringOrEmpty($data, 'human_time_estimate'),
            ApiObjectReader::readStringOrEmpty($data, 'human_total_time_spent')
        );
    }


    # Accessors
    public function getTimeEstimate() : int { return $this->m_timeEstimate; }
    public function getTotalTimeSpent() : int { return $this->m_totalTimeSpent; }
    public function getHumanTimeEstimate() : string { return $this->m_humanTimeEstimate; }
    public function getHumanTotalTimeSpent() : string { return $this->m_humanTotalTimeSpent; }
}
