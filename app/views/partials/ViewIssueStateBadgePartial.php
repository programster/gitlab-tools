<?php

/*
 * An issue's state, as a badge: green while it's open, grey once it's closed.
 */

use Programster\AbstractView\AbstractView;
use Programster\GitlabSdk\Enums\IssueState;

final class ViewIssueStateBadgePartial extends AbstractView
{
    private readonly IssueState $m_state;


    public function __construct(IssueState $state)
    {
        $this->m_state = $state;
    }


    protected function renderContent() : void
    {
        [$tone, $label] = match ($this->m_state) {
            IssueState::OPENED => ["tone-success", "Open"],
            IssueState::CLOSED => ["tone-neutral", "Closed"],
        };
?>
<span class="badge <?= $tone; ?>"><?= $label; ?></span>
<?php
    }
}
