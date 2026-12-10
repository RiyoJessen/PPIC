<?php

declare(strict_types=1);

namespace App\Services;

class ProductionActivityStatus
{
    public static function fromRecord(array $production): ?string
    {
        $hasStartedAt = self::hasTimestamp($production['production_started_at'] ?? null);
        $hasFinishedAt = self::hasTimestamp($production['production_finished_at'] ?? null);
        $quantity = $production['quantity'] ?? null;
        $hasFinalQuantity = is_numeric($quantity)
            && is_finite((float) $quantity)
            && (float) $quantity >= 0;

        if ($hasStartedAt && $hasFinishedAt && $hasFinalQuantity) {
            return 'completed';
        }

        if ($hasStartedAt && ! $hasFinishedAt && ! $hasFinalQuantity) {
            return 'in_progress';
        }

        return null;
    }

    private static function hasTimestamp(mixed $value): bool
    {
        return is_string($value)
            && trim($value) !== ''
            && strtotime($value) !== false;
    }
}
