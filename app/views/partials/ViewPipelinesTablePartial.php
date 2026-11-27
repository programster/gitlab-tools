<?php

/*
 * An empty table of pipelines, whose rows the Pipelines page's script fills in.
 */

use Programster\AbstractView\AbstractView;

final class ViewPipelinesTablePartial extends AbstractView
{
    private readonly string $m_rowsId;


    /**
     * @param string $rowsId - the ID to give its tbody, which the script finds it by.
     */
    public function __construct(string $rowsId)
    {
        $this->m_rowsId = $rowsId;
    }


    protected function renderContent() : void
    {
?>
<div class="table-responsive">
    <table class="table table-sm align-middle">
        <thead>
            <tr>
                <th scope="col">Project</th>
                <th scope="col">Pipeline</th>
                <th scope="col">Branch or tag</th>
                <th scope="col">Status</th>
                <th scope="col">Jobs</th>
                <th scope="col">Started by</th>
                <th scope="col">Created</th>
            </tr>
        </thead>
        <tbody id="<?= htmlspecialchars($this->m_rowsId); ?>"></tbody>
    </table>
</div>
<?php
    }
}
