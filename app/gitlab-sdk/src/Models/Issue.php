<?php

/*
 * A GitLab issue.
 */

namespace Programster\GitlabSdk\Models;

use Programster\GitlabSdk\Enums\IssueState;
use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;
use Programster\GitlabSdk\Internal\ApiObjectReader;

final readonly class Issue
{
    private int $m_id;
    private int $m_projectId;
    private string $m_title;
    private string $m_description;
    private IssueState $m_state;
    private string $m_webUrl;
    private string $m_assigneeName;
    private TimeStats $m_timeStats;

    /** @var string[] */
    private array $m_labels;


    /**
     * @param int $id - the issue's ID, which is unique across GitLab (not its number within its project).
     * @param int $projectId - the ID of the project it belongs to.
     * @param string $title - its title.
     * @param string $description - its description, or an empty string if it hasn't one.
     * @param IssueState $state - whether it's open or closed.
     * @param string $webUrl - the address of its page in GitLab.
     * @param string $assigneeName - the name of the person it's assigned to, or an empty string if it isn't.
     * @param TimeStats $timeStats - its estimate, and the time spent on it.
     * @param string ...$labels - its labels.
     */
    public function __construct(
        int $id,
        int $projectId,
        string $title,
        string $description,
        IssueState $state,
        string $webUrl,
        string $assigneeName,
        TimeStats $timeStats,
        string ...$labels
    )
    {
        $this->m_id = $id;
        $this->m_projectId = $projectId;
        $this->m_title = $title;
        $this->m_description = $description;
        $this->m_state = $state;
        $this->m_webUrl = $webUrl;
        $this->m_assigneeName = $assigneeName;
        $this->m_timeStats = $timeStats;
        $this->m_labels = array_values($labels);
    }


    /**
     * Create an issue from one of the objects in GitLab's issues API responses.
     * @throws ExceptionUnexpectedResponse - if the object is missing a field, or one is of the wrong type or value.
     */
    public static function createFromApiObject(\stdClass $data) : self
    {
        $stateValue = ApiObjectReader::readString($data, 'state');
        $state = IssueState::tryFrom($stateValue);

        if ($state === null)
        {
            throw new ExceptionUnexpectedResponse("GitLab gave an issue the unknown state " . json_encode($stateValue));
        }

        $assignee = $data->assignee ?? null;
        $assigneeName = ($assignee instanceof \stdClass) ? ApiObjectReader::readString($assignee, 'name') : "";

        return new self(
            ApiObjectReader::readInt($data, 'id'),
            ApiObjectReader::readInt($data, 'project_id'),
            ApiObjectReader::readString($data, 'title'),
            ApiObjectReader::readStringOrEmpty($data, 'description'),
            $state,
            ApiObjectReader::readString($data, 'web_url'),
            $assigneeName,
            TimeStats::createFromApiObject(ApiObjectReader::readObject($data, 'time_stats')),
            ...ApiObjectReader::readStringList($data, 'labels')
        );
    }


    # Accessors
    public function getId() : int { return $this->m_id; }
    public function getProjectId() : int { return $this->m_projectId; }
    public function getTitle() : string { return $this->m_title; }
    public function getDescription() : string { return $this->m_description; }
    public function getState() : IssueState { return $this->m_state; }
    public function getWebUrl() : string { return $this->m_webUrl; }
    public function getAssigneeName() : string { return $this->m_assigneeName; }
    public function getTimeStats() : TimeStats { return $this->m_timeStats; }

    /** @return string[] */
    public function getLabels() : array { return $this->m_labels; }
}
