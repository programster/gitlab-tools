<?php

/*
 * A section's icon, as an inline SVG, coloured by the text around it.
 */

use Programster\AbstractView\AbstractView;

final class ViewIconPartial extends AbstractView
{
    private readonly SiteSection $m_section;


    public function __construct(SiteSection $section)
    {
        $this->m_section = $section;
    }


    protected function renderContent() : void
    {
?>
<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    <path d="<?= htmlspecialchars($this->m_section->getIconPathData()); ?>"/>
</svg>
<?php
    }
}
