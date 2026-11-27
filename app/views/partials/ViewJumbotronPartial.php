<?php

/*
 * A page's heading, with a line or two of introduction under it.
 */

use Programster\AbstractView\AbstractView;

final class ViewJumbotronPartial extends AbstractView
{
    private readonly string $m_title;
    private readonly string $m_introduction;


    /**
     * @param string $title - the heading, as plain text.
     * @param string $introduction - the introduction, as plain text, or "" for none.
     */
    public function __construct(string $title, string $introduction)
    {
        $this->m_title = $title;
        $this->m_introduction = $introduction;
    }


    protected function renderContent() : void
    {
?>
<div class="py-5 mb-4 bg-body-tertiary text-center">
    <h1><?= htmlspecialchars($this->m_title); ?></h1>
    <?php if ($this->m_introduction !== "") { ?>
        <p class="lead mb-0"><?= nl2br(htmlspecialchars($this->m_introduction)); ?></p>
    <?php } ?>
</div>
<?php
    }
}
