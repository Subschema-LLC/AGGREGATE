<?php

declare(strict_types=1);

namespace App\Entities\Operations;

/**
 * Pure validation rules for processing_tasks rows.
 */
final class TaskRecordRules
{
    public static function assertType(string $type): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $type) !== 1) {
            throw new \InvalidArgumentException('A task type must be a short lowercase code.');
        }
    }

    public static function assertFingerprint(?string $fingerprint): void
    {
        if ($fingerprint !== null && preg_match('/^[\x21-\x7e]{1,64}$/D', $fingerprint) !== 1) {
            throw new \InvalidArgumentException(
                'A task fingerprint must be 1-64 printable ASCII characters.',
            );
        }
    }

    public static function assertLockKey(string $lockKey): void
    {
        if (preg_match('/^[\x21-\x7e]{1,255}$/D', $lockKey) !== 1) {
            throw new \InvalidArgumentException(
                'A batch lock key must be 1-255 printable ASCII characters.',
            );
        }
    }
}
