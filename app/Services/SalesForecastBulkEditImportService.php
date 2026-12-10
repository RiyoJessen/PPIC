<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

class SalesForecastBulkEditImportService
{
    private const MONTH_ALIASES = [
        1 => ['jan', 'januari', 'january'],
        2 => ['feb', 'februari', 'february'],
        3 => ['mar', 'maret', 'march'],
        4 => ['apr', 'april'],
        5 => ['mei', 'may'],
        6 => ['jun', 'juni', 'june'],
        7 => ['jul', 'juli', 'july'],
        8 => ['agu', 'agt', 'agustus', 'aug', 'august'],
        9 => ['sep', 'september'],
        10 => ['okt', 'oct', 'oktober', 'october'],
        11 => ['nov', 'november'],
        12 => ['des', 'dec', 'desember', 'december'],
    ];

    public static function parse(string $filePath, string $extension): array
    {
        if ($extension === 'csv') {
            $matrix = self::readCsv($filePath);
            $parsed = self::parseWideMatrix($matrix);
            if ($parsed === null) {
                throw new InvalidArgumentException('CSV harus berisi kolom Kode Produk dan kolom bulan Januari sampai Desember.');
            }

            return $parsed;
        }

        if ($extension !== 'xlsx') {
            throw new InvalidArgumentException('Format file tidak didukung. Gunakan CSV atau Excel .xlsx.');
        }
        try {
            $sheets = RawMaterialWorkbookImportService::readWorkbookSheets($filePath);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('File Excel .xlsx tidak dapat dibaca.', 0, $exception);
        }
        foreach ($sheets as $matrix) {
            $parsed = self::parseWideMatrix($matrix);
            if ($parsed !== null) return $parsed;
        }

        $monthly = SalesForecastWorkbookImportService::parseWorkbookSheets($sheets);
        $byCode = [];
        foreach ($monthly as $month => $rows) {
            foreach ($rows as $row) {
                $code = trim((string) $row['code']);
                $byCode[$code] ??= ['code' => $code, 'name' => (string) $row['name'], 'months' => []];
                $byCode[$code]['months']['m'.(int) $month] = (float) $row['quantity'];
            }
        }

        return self::validateRows(array_values($byCode));
    }

    private static function readCsv(string $filePath): array
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) throw new InvalidArgumentException('File CSV tidak dapat dibaca.');
        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            throw new InvalidArgumentException('File CSV kosong.');
        }
        $delimiter = ',';
        $counts = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        rewind($handle);
        $matrix = [];
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
            // Some spreadsheet exports wrap the entire CSV line in quotes,
            // leaving fgetcsv with one cell instead of the individual columns.
            if (count($row) === 1 && isset($row[0])) {
                $line = (string) $row[0];
                if (strlen($line) >= 2 && $line[0] === '"' && str_ends_with($line, '"')) {
                    $unwrapped = str_replace('""', '"', substr($line, 1, -1));
                    $candidate = str_getcsv($unwrapped, $delimiter, '"', '\\');
                    if (count($candidate) > 1) $row = $candidate;
                }
            }
            if (isset($row[0])) $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
            $matrix[] = $row;
        }
        fclose($handle);

        return $matrix;
    }

    private static function parseWideMatrix(array $matrix): ?array
    {
        if ($matrix === [] || ! is_array($matrix[0] ?? null)) return null;
        // XLSX sheets from RawMaterialWorkbookImportService are returned as
        // rows keyed by their header text, while CSV sheets are numeric rows.
        // Convert keyed XLSX rows to the same matrix shape before parsing.
        $firstRowKeys = array_keys($matrix[0]);
        if ($firstRowKeys !== range(0, count($firstRowKeys) - 1)) {
            $columnNames = $firstRowKeys;
            $dataRows = [];
            foreach ($matrix as $row) {
                $dataRows[] = array_map(static fn ($column) => $row[$column] ?? '', $columnNames);
            }
            $matrix = array_merge([$columnNames], $dataRows);
        }

        $headers = [];
        foreach ($matrix[0] as $index => $value) {
            $token = self::normalize((string) $value);
            if (in_array($token, ['kodeproduk', 'productcode', 'code', 'nomorproduk', 'nomormaterial'], true)) $headers['code'] = $index;
            if (in_array($token, ['namaproduk', 'productname', 'name'], true)) $headers['name'] = $index;
            $month = self::monthFromHeader($token);
            if ($month !== null) $headers['m'.$month] = $index;
        }
        if (! isset($headers['code']) || count(array_filter(array_keys($headers), static fn ($key) => str_starts_with((string) $key, 'm'))) === 0) return null;

        $rows = [];
        $seen = [];
        foreach (array_slice($matrix, 1) as $line => $cells) {
            $code = trim((string) ($cells[$headers['code']] ?? ''));
            if ($code === '') continue;
            if (isset($seen[$code])) throw new InvalidArgumentException('Kode produk '.$code.' muncul lebih dari sekali pada baris data.');
            $seen[$code] = true;
            $months = [];
            foreach ($headers as $key => $index) {
                if (! str_starts_with((string) $key, 'm')) continue;
                $raw = trim((string) ($cells[$index] ?? ''));
                if ($raw === '') continue;
                $value = self::parseNumber($raw);
                if ($value === null || $value < 0 || $value > 999999999) {
                    throw new InvalidArgumentException('Nilai forecast pada baris '.($line + 2).' harus angka dari 0 sampai 999.999.999.');
                }
                $months[$key] = $value;
            }
            if ($months !== []) {
                $rows[] = ['code' => $code, 'name' => trim((string) ($cells[$headers['name'] ?? -1] ?? '')), 'months' => $months];
            }
        }

        return self::validateRows($rows);
    }

    private static function validateRows(array $rows): array
    {
        if ($rows === []) throw new InvalidArgumentException('Tidak ada nilai forecast yang terisi pada file.');
        return $rows;
    }

    private static function monthFromHeader(string $token): ?int
    {
        if (preg_match('/^(?:m|bulan)?(0?[1-9]|1[0-2])$/', $token, $match)) return (int) $match[1];
        foreach (self::MONTH_ALIASES as $month => $aliases) {
            foreach ($aliases as $alias) {
                if ($token === $alias || $token === 'forecast'.$alias || $token === $alias.'forecast' || $token === 'qty'.$alias) return $month;
            }
        }
        return null;
    }

    private static function parseNumber(string $value): ?float
    {
        $value = preg_replace('/\s+/', '', $value);
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $value)) {
            $value = str_replace('.', '', $value);
        }
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    private static function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower(trim($value), 'UTF-8')) ?? '';
    }
}
