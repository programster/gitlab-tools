<?php

/*
 * One log's page: its level, time, full message, and each item of its context.
 */

use Programster\AbstractView\AbstractView;

final class ViewLogPage extends AbstractView
{
    private readonly LogEntry $m_log;


    public function __construct(LogEntry $log)
    {
        $this->m_log = $log;
    }


    protected function renderContent() : void
    {
        $createdAt = $this->m_log->getCreatedAt();
        $rawJson = json_encode($this->m_log->getContext(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
<?= new ViewJumbotronPartial("Log", ""); ?>
<div class="container">
    <p><a href="/logs">&larr; All logs</a></p>

    <dl class="row">
        <dt class="col-sm-2">Level</dt>
        <dd class="col-sm-10"><?= new ViewLogLevelBadgePartial($this->m_log->getLevel()); ?></dd>

        <dt class="col-sm-2">Time</dt>
        <dd class="col-sm-10">
            <?= htmlspecialchars(TimeDisplay::format($createdAt, true)); ?>
            <span class="text-body-secondary">(<?= htmlspecialchars(TimeDisplay::describeAgo($createdAt)); ?>)</span>
        </dd>

        <dt class="col-sm-2">ID</dt>
        <dd class="col-sm-10"><code><?= htmlspecialchars($this->m_log->getId()); ?></code></dd>

        <dt class="col-sm-2">Message</dt>
        <dd class="col-sm-10">
            <pre class="log-message mb-0"><?= htmlspecialchars($this->m_log->getMessage()); ?></pre>
        </dd>
    </dl>

    <h2 class="h5">Context</h2>
    <?php if (count($this->m_log->getContext()) === 0) { ?>
        <p class="text-body-secondary">None.</p>
    <?php } else { ?>
        <table class="table table-sm align-top">
            <tbody>
                <?php foreach ($this->m_log->getContext() as $key => $value) { ?>
                    <tr>
                        <th scope="row" class="text-nowrap"><?= htmlspecialchars((string) $key); ?></th>
                        <td><?= self::renderContextValue($value); ?></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
        <details>
            <summary>Raw JSON</summary>
            <pre class="log-message"><?= htmlspecialchars((string) $rawJson); ?></pre>
        </details>
    <?php } ?>
</div>
<?php
    }


    /**
     * Show a context value as HTML: lists and objects as indented JSON, text with line breaks in a <pre>, and anything
     * else as it is.
     */
    private static function renderContextValue(mixed $value) : string
    {
        if (is_array($value))
        {
            $json = (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            $html = '<pre class="log-message mb-0">' . htmlspecialchars($json) . '</pre>';
        }
        elseif (is_string($value) && str_contains($value, "\n"))
        {
            $html = '<pre class="log-message mb-0">' . htmlspecialchars($value) . '</pre>';
        }
        else
        {
            $text = is_scalar($value) ? var_export($value, true) : "null";
            $html = htmlspecialchars(is_string($value) ? $value : $text);
        }

        return $html;
    }
}
