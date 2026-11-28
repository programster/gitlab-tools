<?php

/*
 * A page's header: its title, an optional line or two describing it, and optionally some actions (e.g. buttons), to
 * the right.
 */

use Programster\AbstractView\AbstractView;

final class ViewPageHeaderPartial extends AbstractView
{
    private readonly string $m_title;
    private readonly string $m_description;
    private readonly string $m_actionsHtml;


    /**
     * @param string $title - the page's title, as plain text.
     *
     * @param string $description - what the page is for, as plain text, which may have line breaks, or "" for none.
     *
     * @param AbstractView|null $actions - the actions to show beside the title (e.g. a partial of buttons), or null for
     * none.
     */
    public function __construct(string $title, string $description, ?AbstractView $actions = null)
    {
        $this->m_title = $title;
        $this->m_description = $description;
        $this->m_actionsHtml = ($actions === null) ? "" : (string) $actions;
    }


    protected function renderContent() : void
    {
?>
<header class="page-header">
    <div>
        <h1 class="page-title"><?= htmlspecialchars($this->m_title); ?></h1>
        <?php if ($this->m_description !== "") { ?>
            <p class="page-description"><?= htmlspecialchars($this->m_description); ?></p>
        <?php } ?>
    </div>
    <?php if ($this->m_actionsHtml !== "") { ?>
        <div class="page-actions"><?= $this->m_actionsHtml; ?></div>
    <?php } ?>
</header>
<?php
    }
}
