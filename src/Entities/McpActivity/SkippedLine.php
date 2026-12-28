<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/** Why a line was not stored, as the count of such lines is named in the answer. */
enum SkippedLine: string
{
    case Malformed = 'skipped_malformed';
    case UnknownField = 'skipped_unknown_field';
    case Excluded = 'skipped_excluded';
}
