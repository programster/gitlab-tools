<?php

/*
 * The site's footer.
 */

use Programster\AbstractView\AbstractView;

final class ViewFooterPartial extends AbstractView
{
    protected function renderContent() : void
    {
?>
<footer class="py-3 mt-4 bg-body-tertiary text-center text-body-secondary">
    <small>Gitlab Tools</small>
</footer>
<?php
    }
}
