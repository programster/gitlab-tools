<?php

/*
 * The HTML shell for the pages seen before signing in (just the sign-in page): the <head>, and the page in the middle
 * of the screen, without the sidebar, whose sections can't be opened yet.
 */

namespace App\Views;

use Programster\AbstractView\AbstractView;

final class ViewSignedOutShell extends AbstractView
{
    private readonly AbstractView $m_page;
    private readonly string $m_title;


    /**
     * @param AbstractView $page - the page to put in the shell.
     * @param string $title - the page's title, for the browser tab.
     */
    public function __construct(AbstractView $page, string $title)
    {
        $this->m_page = $page;
        $this->m_title = $title;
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
    <meta name="robots" content="noindex">
    <title><?= $title; ?></title>
    <link rel="stylesheet" href="/css/site.css">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
</head>
<body>
    <main class="signed-out">
        <?= $this->m_page; ?>
    </main>
</body>
</html>
<?php
    }
}
