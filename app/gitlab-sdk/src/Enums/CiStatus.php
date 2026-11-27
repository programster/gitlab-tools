<?php

/*
 * The status of a CI/CD pipeline or job, which GitLab gives both of from the same set.
 */

namespace Programster\GitlabSdk\Enums;

enum CiStatus : string
{
    case CREATED = "created";
    case WAITING_FOR_RESOURCE = "waiting_for_resource";
    case PREPARING = "preparing";
    case PENDING = "pending";
    case RUNNING = "running";
    case CANCELING = "canceling";
    case SUCCESS = "success";
    case FAILED = "failed";
    case CANCELED = "canceled";
    case SKIPPED = "skipped";
    case MANUAL = "manual";
    case SCHEDULED = "scheduled";


    /**
     * Whether it's still going: running, or waiting to run (e.g. for a runner, or for a resource group). A pipeline
     * or job that's waiting for someone to start it by hand, or for a scheduled time, isn't.
     */
    public function isActive() : bool
    {
        return match ($this) {
            self::CREATED, self::WAITING_FOR_RESOURCE, self::PREPARING, self::PENDING => true,
            self::RUNNING, self::CANCELING => true,
            self::SUCCESS, self::FAILED, self::CANCELED, self::SKIPPED, self::MANUAL, self::SCHEDULED => false,
        };
    }


    /**
     * Whether it's over, and won't change unless it's retried: it succeeded, failed, was cancelled or was skipped.
     * One that's waiting for someone to start a manual job, or for a scheduled time, isn't finished.
     */
    public function isFinished() : bool
    {
        return match ($this) {
            self::SUCCESS, self::FAILED, self::CANCELED, self::SKIPPED => true,
            self::CREATED, self::WAITING_FOR_RESOURCE, self::PREPARING, self::PENDING, self::RUNNING => false,
            self::CANCELING, self::MANUAL, self::SCHEDULED => false,
        };
    }


    /**
     * Whether a job or pipeline in this status can be cancelled, as GitLab allows: when it's running, waiting to run,
     * or waiting for its scheduled time.
     */
    public function isCancelable() : bool
    {
        return match ($this) {
            self::CREATED, self::WAITING_FOR_RESOURCE, self::PREPARING, self::PENDING => true,
            self::RUNNING, self::SCHEDULED => true,
            self::CANCELING, self::SUCCESS, self::FAILED, self::CANCELED, self::SKIPPED, self::MANUAL => false,
        };
    }
}
