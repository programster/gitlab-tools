<?php

/*
 * The site's navigation bar, which highlights the link to the page it's on.
 */

use Programster\AbstractView\AbstractView;

final class ViewNavbarPartial extends AbstractView
{
    # Each link's text, by its path.
    private const array LINKS = [
        "/" => "Home",
        "/projects" => "Projects",
        "/issues" => "Issues",
        "/pipelines" => "Pipelines",
        "/registry" => "Registry images",
        "/projects/export-all" => "Export everything",
        "/logs" => "Logs",
        "/settings" => "Settings",
    ];

    private readonly string $m_currentPath;


    /**
     * @param string $currentPath - the path of the page it's on, e.g. "/projects".
     */
    public function __construct(string $currentPath)
    {
        $this->m_currentPath = $currentPath;
    }


    protected function renderContent() : void
    {
?>
<nav class="navbar navbar-expand-md bg-dark" data-bs-theme="dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="/">Gitlab Tools</a>
        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#site-navbar"
            aria-controls="site-navbar"
            aria-expanded="false"
            aria-label="Toggle navigation"
        >
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="site-navbar">
            <ul class="navbar-nav">
                <?php foreach (self::LINKS as $path => $text) { ?>
                    <?php $isActive = ($path === $this->m_currentPath); ?>
                    <li class="nav-item">
                        <a
                            class="nav-link<?= $isActive ? " active" : ""; ?>"
                            href="<?= htmlspecialchars($path); ?>"
                            <?= $isActive ? 'aria-current="page"' : ""; ?>
                        ><?= htmlspecialchars($text); ?></a>
                    </li>
                <?php } ?>
            </ul>
        </div>
    </div>
</nav>
<script src="/libs/bootstrap-5.3.9/js/bootstrap.bundle.min.js"></script>
<?php
    }
}
