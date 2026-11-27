<?php

/*
 * A burndown chart of a project's estimated hours remaining over time, with a prediction of when it'll reach zero, at
 * the rate work was done over the last few records. Its page's entry module draws it as an SVG, with BurndownChart.ts,
 * from the data in its data-chart attribute.
 */

use Programster\AbstractView\AbstractView;

final class ViewBurndownChartPartial extends AbstractView
{
    # The work rate to assume (hours worked per hour) when there aren't enough records to work one out: 8 hours a day.
    private const float DEFAULT_WORK_RATE = 0.3;

    # The lowest work rate to assume, so the prediction always reaches zero.
    private const float MINIMUM_WORK_RATE = 0.1;

    # How many of the latest records to work the rate out from.
    private const int NUM_RECORDS_FOR_WORK_RATE = 3;

    /** @var array<int, array{0: int, 1: float}> - each record: when (a UTC Unix timestamp), and the hours remaining. */
    private readonly array $m_points;

    # When the hours remaining are predicted to reach zero, as a UTC Unix timestamp, or 0 if there are no records.
    private readonly int $m_predictedCompletion;


    public function __construct(ProgressLogCollection $logs)
    {
        $points = [];

        foreach ($logs as $log)
        {
            $points[] = [$log->getRecordedAt(), round($log->getSecondsRemaining() / 3600, 2)];
        }

        if (count($logs) > 0)
        {
            $lastLog = $logs->last();
            $secondsToFinish = (int) round($lastLog->getSecondsRemaining() / self::calculateWorkRate($logs));
            $this->m_predictedCompletion = $lastLog->getRecordedAt() + $secondsToFinish;
        }
        else
        {
            $this->m_predictedCompletion = 0;
        }

        $this->m_points = $points;
    }


    protected function renderContent() : void
    {
        $chartData = ['points' => $this->m_points, 'predicted_completion' => $this->m_predictedCompletion];
        $encodedData = htmlspecialchars(json_encode($chartData, JSON_THROW_ON_ERROR));
?>
<figure class="burndown-chart" data-chart="<?= $encodedData; ?>">
    <svg class="burndown-chart-svg" role="img" aria-label="Burndown chart of the hours remaining"></svg>
    <figcaption class="small text-body-secondary">
        Estimated hours remaining on the open issues. The dashed line is when they're predicted to reach zero, at the
        rate of the latest records.
    </figcaption>
</figure>
<?php
    }


    /**
     * Work out how many hours of work were done per hour, over the latest records.
     */
    private static function calculateWorkRate(ProgressLogCollection $logs) : float
    {
        $workRate = self::DEFAULT_WORK_RATE;

        if (count($logs) >= self::NUM_RECORDS_FOR_WORK_RATE)
        {
            $latest = $logs->last();
            $earliest = $logs[count($logs) - self::NUM_RECORDS_FOR_WORK_RATE];
            $timeDiff = $latest->getRecordedAt() - $earliest->getRecordedAt();
            $workDone = $latest->getSecondsWorked() - $earliest->getSecondsWorked();

            if ($timeDiff > 0)
            {
                $workRate = max($workDone / $timeDiff, self::MINIMUM_WORK_RATE);
            }
        }

        return $workRate;
    }
}
