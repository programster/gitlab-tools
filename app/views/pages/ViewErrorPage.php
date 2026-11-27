<?php

/*
 * A page explaining why another page couldn't be shown, e.g. as GitLab refused the access token, with a link to the
 * Settings page when changing the settings could fix it.
 */

use Programster\AbstractView\AbstractView;

final class ViewErrorPage extends AbstractView
{
    private readonly string $m_title;
    private readonly string $m_message;
    private readonly bool $m_isFixedInSettings;


    /**
     * @param string $title - the page's heading.
     * @param string $message - what went wrong, as plain text.
     * @param bool $isFixedInSettings - whether to link to the Settings page, as changing the settings may fix it.
     */
    public function __construct(string $title, string $message, bool $isFixedInSettings)
    {
        $this->m_title = $title;
        $this->m_message = $message;
        $this->m_isFixedInSettings = $isFixedInSettings;
    }


    protected function renderContent() : void
    {
?>
<?= new ViewJumbotronPartial($this->m_title, ""); ?>
<div class="container">
    <div class="alert alert-danger">
        <p class="mb-0"><?= htmlspecialchars($this->m_message); ?></p>
    </div>
    <?php if ($this->m_isFixedInSettings) { ?>
        <a class="btn btn-primary" href="/settings">Check the settings</a>
    <?php } ?>
</div>
<?php
    }
}
