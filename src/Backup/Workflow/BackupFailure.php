<?php

namespace App\Backup\Workflow;

final class BackupFailure
{
    public const string LOG_MESSAGE = 'Backup failed';

    public const string STEP_CONTEXT = 'failed_step';
}
