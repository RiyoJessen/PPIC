<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

class FormulaRequirementCalculator
{
    public static function estimateMaximumOutputKg(
        float $batchSize,
        string $batchUnit,
        array $items
    ): ?float {
        $batchKilograms = self::massUnitToKilograms($batchUnit);
        if (! is_finite($batchSize) || $batchSize <= 0
            || $batchKilograms === null || $items === []) {
            return null;
        }

        $batchSizeKg = $batchSize * $batchKilograms;
        if (! is_finite($batchSizeKg) || $batchSizeKg <= 0) {
            return null;
        }

        $maximumBatches = INF;
        foreach ($items as $item) {
            if (! is_array($item)) {
                return null;
            }

            $quantityPerBatch = $item['quantity_per_batch'] ?? null;
            $availableStock = $item['available_stock'] ?? null;
            $formulaUnit = $item['unit'] ?? null;
            $materialUnit = $item['material_unit'] ?? null;
            if (! is_numeric($quantityPerBatch) || ! is_finite((float) $quantityPerBatch)
                || (float) $quantityPerBatch <= 0
                || ! is_numeric($availableStock) || ! is_finite((float) $availableStock)
                || (float) $availableStock < 0
                || ! is_string($formulaUnit) || trim($formulaUnit) === ''
                || ! is_string($materialUnit) || trim($materialUnit) === '') {
                return null;
            }

            $requiredQuantity = (float) $quantityPerBatch;
            $stockQuantity = (float) $availableStock;
            if (self::normalizeUnit($formulaUnit) !== self::normalizeUnit($materialUnit)) {
                $formulaKilograms = self::massUnitToKilograms($formulaUnit);
                $stockKilograms = self::massUnitToKilograms($materialUnit);
                if ($formulaKilograms === null || $stockKilograms === null) {
                    return null;
                }

                $requiredQuantity *= $formulaKilograms;
                $stockQuantity *= $stockKilograms;
            }

            $batchCapacity = $stockQuantity / $requiredQuantity;
            if (! is_finite($batchCapacity) || $batchCapacity < 0) {
                return null;
            }

            $wholeBatches = floor($batchCapacity + (1e-10 * max(1.0, abs($batchCapacity))));
            $maximumBatches = min($maximumBatches, $wholeBatches);
        }

        $maximumOutputKg = $maximumBatches * $batchSizeKg;

        return is_finite($maximumOutputKg) ? $maximumOutputKg : null;
    }

    public static function calculate(
        float $targetOutput,
        float $batchSize,
        array $items
    ): array {
        if (! is_finite($targetOutput) || $targetOutput <= 0
            || ! is_finite($batchSize) || $batchSize <= 0) {
            throw new InvalidArgumentException('Target produksi atau basis batch tidak valid.');
        }

        $scale = $targetOutput / $batchSize;
        foreach ($items as &$item) {
            if (! \is_array($item)) {
                throw new InvalidArgumentException('Daftar material formula tidak valid.');
            }
            $quantityPerBatch = $item['quantity_per_batch'] ?? null;
            $availableStock = $item['available_stock'] ?? 0;
            if (! is_numeric($quantityPerBatch) || ! is_finite((float) $quantityPerBatch) || (float) $quantityPerBatch < 0
                || ! is_numeric($availableStock) || ! is_finite((float) $availableStock) || (float) $availableStock < 0) {
                throw new InvalidArgumentException('Jumlah formula atau stok material tidak valid.');
            }

            $requiredQuantity = (float) $quantityPerBatch * $scale;
            if (! is_finite($requiredQuantity)) {
                throw new InvalidArgumentException('Kebutuhan material melebihi batas perhitungan.');
            }
            $item['required_quantity'] = $requiredQuantity;
            $item['shortage_quantity'] = max(0.0, $requiredQuantity - (float) $availableStock);
        }
        unset($item);

        return [
            'scale' => $scale,
            'items' => $items,
        ];
    }

    private static function normalizeUnit(string $unit): string
    {
        return strtolower(trim($unit));
    }

    private static function massUnitToKilograms(string $unit): ?float
    {
        return match (self::normalizeUnit($unit)) {
            'kg', 'kilogram', 'kilograms' => 1.0,
            'g', 'gram', 'grams' => 0.001,
            'mg', 'milligram', 'milligrams' => 0.000001,
            default => null,
        };
    }
}
