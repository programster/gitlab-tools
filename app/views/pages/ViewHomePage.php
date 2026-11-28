<?php

/*
 * The home page, which says what each part of the site does.
 */

use Programster\AbstractView\AbstractView;

final class ViewHomePage extends AbstractView
{
    protected function renderContent() : void
    {
?>
<?= new ViewPageHeaderPartial("Gitlab Tools", "Tools for looking after your GitLab projects."); ?>
<div class="card-grid">
    <?php foreach (SiteSection::cases() as $section) { ?>
        <?php if ($section !== SiteSection::HOME) { ?>
            <a class="card-link" href="<?= htmlspecialchars($section->getPath()); ?>">
                <span class="card-link-title">
                    <?= new ViewIconPartial($section); ?>
                    <?= htmlspecialchars($section->getLabel()); ?>
                </span>
                <span class="card-link-text"><?= htmlspecialchars($section->getDescription()); ?></span>
            </a>
        <?php } ?>
    <?php } ?>
</div>
<?php
    }
}
