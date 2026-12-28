<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/** Whether the request worked. The reason for a failure is never sent or kept. */
enum ActivityOutcome: string
{
    case Ok = 'ok';
    case Error = 'error';
}
