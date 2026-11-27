<?php

/*
 * The HTML shell that every full page is wrapped in: the <head>, the site's navigation bar and footer, and the page's
 * own content between them. It knows nothing about any page's JavaScript, as each page includes its own entry module.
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
     * @param string $currentPath - the path of the page, e.g. "/projects", so the navigation bar can highlight it.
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
    <title><?= $title; ?></title>
    <link rel="stylesheet" href="/libs/bootstrap-5.3.9/css/bootstrap.min.css">
    <link rel="stylesheet" href="/css/site.css">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
</head>
<body class="d-flex flex-column min-vh-100">
    <?= new ViewNavbarPartial($this->m_currentPath); ?>
    <main class="flex-grow-1">
        <?= $this->m_page; ?>
    </main>
    <?= new ViewFooterPartial(); ?>
</body>
</html>
<?php
    }
}
