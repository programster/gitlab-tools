<?php

/*
 * A log's level, as a coloured badge, from grey for debug up to dark red for the most severe.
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
        $classes = match ($this->m_level) {
            LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL => "text-bg-dark border border-danger",
            LogLevel::ERROR => "text-bg-danger",
            LogLevel::WARNING => "text-bg-warning",
            LogLevel::NOTICE => "text-bg-info",
            LogLevel::INFO => "text-bg-primary",
            LogLevel::DEBUG => "text-bg-secondary",
        };
?>
<span class="badge <?= $classes; ?>"><?= htmlspecialchars($this->m_level->value); ?></span>
<?php
    }
}
