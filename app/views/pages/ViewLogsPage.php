<?php

/*
 * The list of logs, newest first, a page at a time, with a form to filter them by level, time and message. The form
 * is a GET form, so a filtered list can be bookmarked. LogsPage.ts makes the level dropdown easier to use.
 */

use Programster\AbstractView\AbstractView;
use Programster\Log\LogLevel;

final class ViewLogsPage extends AbstractView
{
    # How much of each message to show in the list. Each log's page shows all of it.
    private const int MESSAGE_PREVIEW_LENGTH = 200;

    # How many page links to show either side of the current one.
    private const int PAGE_LINK_RADIUS = 2;

    private readonly LogFilter $m_filter;
    private readonly LogEntryCollection $m_logs;
    private readonly int $m_numLogs;
    private readonly int $m_numPages;


    /**
     * @param LogFilter $filter - the filter the logs were loaded with, including which page this is.
     * @param LogEntryCollection $logs - the page's logs.
     * @param int $numLogs - how many logs match the filter, on every page.
     * @param int $numPages - how many pages of them there are.
     */
    public function __construct(LogFilter $filter, LogEntryCollection $logs, int $numLogs, int $numPages)
    {
        $this->m_filter = $filter;
        $this->m_logs = $logs;
        $this->m_numLogs = $numLogs;
        $this->m_numPages = $numPages;
    }


    protected function renderContent() : void
    {
        $filter = $this->m_filter;
        $after = ($filter->getAfter() !== null) ? TimeDisplay::formatForInput($filter->getAfter()) : "";
        $before = ($filter->getBefore() !== null) ? TimeDisplay::formatForInput($filter->getBefore()) : "";
        $firstShown = ($filter->getPage() - 1) * $filter->getPerPage()->value + 1;
        $lastShown = $firstShown + count($this->m_logs) - 1;
        $notifiableLevels = [
            LogLevel::WARNING,
            LogLevel::ERROR,
            LogLevel::CRITICAL,
            LogLevel::ALERT,
            LogLevel::EMERGENCY,
        ];

        $getValue = function (LogLevel $level) : string { return $level->value; };
        $notifiableLevelsJson = json_encode(array_map($getValue, $notifiableLevels), JSON_THROW_ON_ERROR);
        $timeZone = TimeDisplay::TIME_ZONE;
?>
<?= new ViewJumbotronPartial("Logs", "What the site has logged, such as errors, and images it deleted."); ?>
<div class="container-fluid">
    <form method="get" action="/logs" class="row g-3 align-items-end mb-3" id="log-filters-form">
        <div class="col-sm-auto">
            <span class="form-label d-block">Levels</span>
            <div class="dropdown">
                <button
                    class="btn btn-outline-secondary dropdown-toggle"
                    type="button"
                    id="log-levels-button"
                    data-bs-toggle="dropdown"
                    data-bs-auto-close="outside"
                    aria-expanded="false"
                >All levels</button>
                <div class="dropdown-menu p-2">
                    <?php foreach (LogLevel::cases() as $level) { ?>
                        <?php $isChecked = (count($filter->getLevels()) > 0 && $filter->isLevelSelected($level)); ?>
                        <div class="form-check">
                            <input
                                class="form-check-input log-level-checkbox"
                                type="checkbox"
                                name="levels[]"
                                value="<?= htmlspecialchars($level->value); ?>"
                                id="log-level-<?= htmlspecialchars($level->value); ?>"
                                <?= $isChecked ? "checked" : ""; ?>
                            >
                            <label class="form-check-label" for="log-level-<?= htmlspecialchars($level->value); ?>">
                                <?= htmlspecialchars(ucfirst($level->value)); ?>
                            </label>
                        </div>
                    <?php } ?>
                    <div class="d-flex gap-2 mt-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary"
                            id="log-levels-notifiable"
                            data-levels="<?= htmlspecialchars($notifiableLevelsJson); ?>"
                        >Warning or higher</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="log-levels-all">
                            All levels
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-auto">
            <label class="form-label" for="log-filter-after">From (<?= htmlspecialchars($timeZone); ?>)</label>
            <input
                type="datetime-local"
                class="form-control"
                id="log-filter-after"
                name="after"
                value="<?= htmlspecialchars($after); ?>"
            >
        </div>
        <div class="col-sm-auto">
            <label class="form-label" for="log-filter-before">Until (<?= htmlspecialchars($timeZone); ?>)</label>
            <input
                type="datetime-local"
                class="form-control"
                id="log-filter-before"
                name="before"
                value="<?= htmlspecialchars($before); ?>"
            >
        </div>
        <div class="col-sm">
            <label class="form-label" for="log-filter-search">Message contains</label>
            <input
                type="search"
                class="form-control"
                id="log-filter-search"
                name="search"
                value="<?= htmlspecialchars($filter->getSearch()); ?>"
            >
        </div>
        <div class="col-sm-auto">
            <label class="form-label" for="log-filter-per-page">Per page</label>
            <select class="form-select" id="log-filter-per-page" name="per_page">
                <?php foreach (LogsPerPageEnum::cases() as $perPage) { ?>
                    <?php $isSelected = ($perPage === $filter->getPerPage()); ?>
                    <option value="<?= $perPage->value; ?>" <?= $isSelected ? "selected" : ""; ?>>
                        <?= $perPage->value; ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <div class="col-sm-auto">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn btn-outline-secondary" href="/logs">Clear</a>
        </div>
    </form>

    <?php if ($this->m_numLogs === 0) { ?>
        <p class="text-body-secondary">No logs match the filter.</p>
    <?php } else { ?>
        <p class="text-body-secondary">
            Showing <?= $firstShown; ?>&ndash;<?= $lastShown; ?> of <?= $this->m_numLogs; ?> logs, newest first.
        </p>
        <table class="table table-hover table-sm align-top">
            <thead>
                <tr>
                    <th scope="col">Time</th>
                    <th scope="col">Level</th>
                    <th scope="col">Message</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->m_logs as $log) { ?>
                    <?= $this->renderRow($log); ?>
                <?php } ?>
            </tbody>
        </table>
        <?= $this->renderPagination(); ?>
    <?php } ?>
</div>
<script type="module" src="/js/LogsPage.js"></script>
<?php
    }


    private function renderRow(LogEntry $log) : string
    {
        $message = $log->getMessage();

        $preview = (mb_strlen($message) > self::MESSAGE_PREVIEW_LENGTH)
            ? mb_substr($message, 0, self::MESSAGE_PREVIEW_LENGTH) . "…"
            : $message;

        $link = "/logs/" . rawurlencode($log->getId());
        $time = htmlspecialchars(TimeDisplay::format($log->getCreatedAt()));
        $ago = htmlspecialchars(TimeDisplay::describeAgo($log->getCreatedAt()));

        return
            "<tr>"
            . "<td class=\"text-nowrap\">{$time}<br><small class=\"text-body-secondary\">{$ago}</small></td>"
            . "<td>" . new ViewLogLevelBadgePartial($log->getLevel()) . "</td>"
            . "<td class=\"log-message-preview\"><a href=\"" . htmlspecialchars($link) . "\">"
            . htmlspecialchars($preview) . "</a></td>"
            . "</tr>";
    }


    /**
     * The links to the other pages: previous, the first, a few either side of this one, the last, and next. Each
     * keeps the filter.
     */
    private function renderPagination() : string
    {
        $current = $this->m_filter->getPage();
        $html = "";

        if ($this->m_numPages > 1)
        {
            $items = [$this->renderPageLink("Previous", $current - 1, false, $current === 1)];
            $previousPage = 0;

            for ($page = 1; $page <= $this->m_numPages; $page++)
            {
                $isNearCurrent = (abs($page - $current) <= self::PAGE_LINK_RADIUS);

                if ($page === 1 || $page === $this->m_numPages || $isNearCurrent)
                {
                    if ($page > $previousPage + 1)
                    {
                        $items[] = '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                    }

                    $items[] = $this->renderPageLink((string) $page, $page, $page === $current, false);
                    $previousPage = $page;
                }
            }

            $items[] = $this->renderPageLink("Next", $current + 1, false, $current === $this->m_numPages);
            $html = '<nav aria-label="Pages of logs"><ul class="pagination">' . implode("", $items) . '</ul></nav>';
        }

        return $html;
    }


    private function renderPageLink(string $text, int $page, bool $isCurrent, bool $isDisabled) : string
    {
        $classes = "page-item" . ($isCurrent ? " active" : "") . ($isDisabled ? " disabled" : "");

        if ($isDisabled || $isCurrent)
        {
            $link = '<span class="page-link">' . htmlspecialchars($text) . '</span>';
        }
        else
        {
            $url = "/logs?" . http_build_query($this->m_filter->withPage($page)->toQueryParams());
            $link = '<a class="page-link" href="' . htmlspecialchars($url) . '">' . htmlspecialchars($text) . '</a>';
        }

        return "<li class=\"{$classes}\">{$link}</li>";
    }
}
