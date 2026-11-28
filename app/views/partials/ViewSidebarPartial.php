<?php

/*
 * The site's sidebar: its name, a link to each section, highlighting the one the page is in, and a button to sign out.
 */

use Programster\AbstractView\AbstractView;

final class ViewSidebarPartial extends AbstractView
{
    private readonly ?SiteSection $m_currentSection;


    /**
     * @param SiteSection|null $currentSection - the section the page is in, or null if it isn't in any.
     */
    public function __construct(?SiteSection $currentSection)
    {
        $this->m_currentSection = $currentSection;
    }


    protected function renderContent() : void
    {
?>
<nav class="sidebar" aria-label="Sections">
    <a class="sidebar-brand" href="/">
        <img src="/favicon.svg" alt="">
        <span>Gitlab Tools</span>
    </a>
    <ul class="sidebar-nav">
        <?php foreach (SiteSection::cases() as $section) { ?>
            <li>
                <a
                    class="sidebar-link"
                    href="<?= htmlspecialchars($section->getPath()); ?>"
                    <?= ($section === $this->m_currentSection) ? 'aria-current="page"' : ""; ?>
                >
                    <?= new ViewIconPartial($section); ?>
                    <span><?= htmlspecialchars($section->getLabel()); ?></span>
                </a>
            </li>
        <?php } ?>
    </ul>
    <form class="sidebar-sign-out" method="post" action="/sign-out">
        <button type="submit" class="btn btn-sm">Sign out</button>
    </form>
    <p class="sidebar-footer">Times are in UK time.</p>
</nav>
<?php
    }
}
