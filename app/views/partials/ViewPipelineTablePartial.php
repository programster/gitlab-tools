<?php

/*
 * A table of pipelines on the Pipelines page, laid out as GitLab's own list of pipelines: their status, the pipeline
 * (its project, number, commit and branch), who started it, a circle for each stage (which opens a list of the stage's
 * jobs when clicked), and the buttons on the right. PipelinesMonitor.ts fills its rows in from the API.
 */

use Programster\AbstractView\AbstractView;

final class ViewPipelineTablePartial extends AbstractView
{
    private readonly string $m_listId;


    /**
     * @param string $listId - the ID of the element the rows go in, which PipelinesMonitor.ts finds them by.
     */
    public function __construct(string $listId)
    {
        $this->m_listId = $listId;
    }


    protected function renderContent() : void
    {
?>
<div class="pipeline-table" role="table">
    <div class="pipeline-table-head" role="row">
        <div role="columnheader">Status</div>
        <div role="columnheader">Pipeline</div>
        <div role="columnheader">Created by</div>
        <div role="columnheader">Stages</div>
        <div role="columnheader" class="pipeline-cell-actions">Actions</div>
    </div>
    <div class="pipeline-list" id="<?= htmlspecialchars($this->m_listId); ?>" role="rowgroup"></div>
</div>
<?php
    }
}
