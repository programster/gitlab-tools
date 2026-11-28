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
<p class="small"><a href="/logs">&larr; All logs</a></p>
<?= new ViewPageHeaderPartial("Log", ""); ?>
<div class="stack">
    <section class="panel">
        <div class="panel-body">
            <dl class="kv">
                <dt>Level</dt>
                <dd><?= new ViewLogLevelBadgePartial($this->m_log->getLevel()); ?></dd>

                <dt>Time</dt>
                <dd>
                    <?= htmlspecialchars(TimeDisplay::format($createdAt, true)); ?>
                    <span class="muted">(<?= htmlspecialchars(TimeDisplay::describeAgo($createdAt)); ?>)</span>
                </dd>

                <dt>ID</dt>
                <dd class="mono"><?= htmlspecialchars($this->m_log->getId()); ?></dd>

                <dt>Message</dt>
                <dd><pre class="code-block"><?= htmlspecialchars($this->m_log->getMessage()); ?></pre></dd>
            </dl>
        </div>
    </section>

    <section>
        <h2 class="section-title">Context</h2>
        <?php if (count($this->m_log->getContext()) === 0) { ?>
            <p class="empty">None.</p>
        <?php } else { ?>
            <div class="table-wrap">
                <table class="table table-top">
                    <tbody>
                        <?php foreach ($this->m_log->getContext() as $key => $value) { ?>
                            <tr>
                                <th scope="row" class="shrink nowrap"><?= htmlspecialchars((string) $key); ?></th>
                                <td class="break-words"><?= self::renderContextValue($value); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </section>

    <?php if (count($this->m_log->getContext()) > 0) { ?>
        <details>
            <summary>Raw JSON</summary>
            <pre class="code-block"><?= htmlspecialchars((string) $rawJson); ?></pre>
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
            $html = '<pre class="code-block">' . htmlspecialchars($json) . '</pre>';
        }
        elseif (is_string($value) && str_contains($value, "\n"))
        {
            $html = '<pre class="code-block">' . htmlspecialchars($value) . '</pre>';
        }
        else
        {
            $text = is_scalar($value) ? var_export($value, true) : "null";
            $html = htmlspecialchars(is_string($value) ? $value : $text);
        }

        return $html;
    }
}
