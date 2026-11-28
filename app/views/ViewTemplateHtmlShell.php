<?php

/*
 * The HTML shell that every full page is wrapped in: the <head>, the site's sidebar, and the page's own content beside
 * it. It knows nothing about any page's JavaScript, as each page includes its own entry module.
 */

use Programster\AbstractView\AbstractView;

final class ViewTemplateHtmlShell extends AbstractView
{
    private readonly AbstractView $m_page;
    private readonly string $m_title;
    private readonly string $m_currentPath;


    /**
     * @param AbstractView $page - the page to put in the shell, e.g. a ViewHomePage.
     * @param string $title - the page's title, for the browser tab.
     * @param string $currentPath - the path of the page, e.g. "/projects", so the sidebar can highlight its section.
     */
    public function __construct(AbstractView $page, string $title, string $currentPath)
    {
        $this->m_page = $page;
        $this->m_title = $title;
        $this->m_currentPath = $currentPath;
    }


    protected function renderContent() : void
    {
        $title = htmlspecialchars("{$this->m_title} - Gitlab Tools");
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?= $title; ?></title>
    <link rel="stylesheet" href="/css/site.css">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
</head>
<body>
    <div class="app">
        <?= new ViewSidebarPartial(SiteSection::createFromPath($this->m_currentPath)); ?>
        <main class="main">
            <?= $this->m_page; ?>
        </main>
    </div>
</body>
</html>
<?php
    }
}
