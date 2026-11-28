<?php

/*
 * A log's level, as a coloured badge, from grey for debug up to red, in capitals, for the most severe.
 */

use Programster\AbstractView\AbstractView;
use Programster\Log\LogLevel;

final class ViewLogLevelBadgePartial extends AbstractView
{
    private readonly LogLevel $m_level;


    public function __construct(LogLevel $level)
    {
        $this->m_level = $level;
    }


    protected function renderContent() : void
    {
        $tone = match ($this->m_level) {
            LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR => "tone-danger",
            LogLevel::WARNING => "tone-warning",
            LogLevel::NOTICE => "tone-info",
            LogLevel::INFO => "tone-accent",
            LogLevel::DEBUG => "tone-neutral",
        };

        # The most severe levels are shown in capitals, so they stand out from an error.
        $isSevere = in_array($this->m_level, [LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL], true);
        $label = $isSevere ? strtoupper($this->m_level->value) : $this->m_level->value;
?>
<span class="badge <?= $tone; ?>"><?= htmlspecialchars($label); ?></span>
<?php
    }
}
