<?php

/*
 * One log, from the log table that the site's logger (pgsql-logger) writes to.
 */

use Programster\Log\LogLevel;

final readonly class LogEntry
{
    private string $m_id;
    private string $m_message;
    private LogLevel $m_level;
    private float $m_createdAt;

    /** @var array<mixed> - the log's context, decoded from its JSON. */
    private array $m_context;


    /**
     * @param string $id - the log's ID, a UUID.
     * @param string $message - its message.
     * @param LogLevel $level - its level.
     * @param array<mixed> $context - its context, e.g. ['path' => '/registry'].
     * @param float $createdAt - when it was logged, as a UTC Unix timestamp with fractions of a second.
     */
    public function __construct(string $id, string $message, LogLevel $level, array $context, float $createdAt)
    {
        $this->m_id = $id;
        $this->m_message = $message;
        $this->m_level = $level;
        $this->m_context = $context;
        $this->m_createdAt = $createdAt;
    }


    /**
     * Create an entry from a row of the log table.
     * @param array<int|string, string|null> $row - the row, as pg_fetch_assoc() gives it.
     * @throws UnexpectedValueException - if the row has an unknown level, or context that isn't JSON.
     */
    public static function createFromDatabaseRow(array $row) : self
    {
        $level = LogLevel::tryFrom((string) ($row['level'] ?? ""));

        if ($level === null)
        {
            throw new UnexpectedValueException("A log has the unknown level " . json_encode($row['level'] ?? null));
        }

        try
        {
            $context = json_decode((string) ($row['context'] ?? "{}"), true, 512, JSON_THROW_ON_ERROR);
        }
        catch (JsonException $exception)
        {
            throw new UnexpectedValueException("A log's context isn't valid JSON.", 0, $exception);
        }

        return new self(
            (string) ($row['id'] ?? ""),
            (string) ($row['message'] ?? ""),
            $level,
            is_array($context) ? $context : ['context' => $context],
            (float) ($row['created_at'] ?? 0)
        );
    }


    # Accessors
    public function getId() : string { return $this->m_id; }
    public function getMessage() : string { return $this->m_message; }
    public function getLevel() : LogLevel { return $this->m_level; }
    public function getCreatedAt() : float { return $this->m_createdAt; }

    /** @return array<mixed> */
    public function getContext() : array { return $this->m_context; }
}
