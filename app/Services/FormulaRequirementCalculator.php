<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

class FormulaRequirementCalculator
{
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
}
