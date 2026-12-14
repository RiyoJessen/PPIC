<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class ProductionRealization
{
    private const TIMEZONE = 'Asia/Jakarta';

    public static function validateDate(mixed $value, string $plannedStart, ?string $today = null): ?string
    {
        if (! is_string($value) || ! self::isDate($value)) {
            return 'Tanggal realisasi wajib diisi dengan format tanggal yang valid.';
        }
        if ($value < $plannedStart) {
            return 'Tanggal realisasi tidak boleh sebelum tanggal awal rencana.';
        }
        $today ??= self::today();
        if ($value > $today) {
            return 'Tanggal realisasi tidak boleh menggunakan tanggal di masa depan.';
        }

        return null;
    }

    public static function defaultDate(string $plannedStart, ?string $today = null): string
    {
        $today ??= self::today();

        return $today < $plannedStart ? $plannedStart : $today;
    }

    /** @return array{label:string, tone:string, days:int} */
    public static function scheduleDifference(string $plannedEnd, string $actualEnd): array
    {
        $planned = self::date($plannedEnd);
        $actual = self::date($actualEnd);
        $days = (int) $planned->diff($actual)->format('%a');
        if ($actualEnd > $plannedEnd) {
            return ['label' => "Terlambat {$days} hari", 'tone' => 'danger', 'days' => $days];
        }
        if ($actualEnd < $plannedEnd) {
            return ['label' => "Lebih cepat {$days} hari", 'tone' => 'success', 'days' => $days];
        }

        return ['label' => 'Tepat waktu', 'tone' => 'success', 'days' => 0];
    }

    public static function formatIndonesianDate(string $date): string
    {
        $months = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $value = self::date($date);

        return $value->format('d').' '.$months[(int) $value->format('n')].' '.$value->format('Y');
    }

    public static function formatIndonesianQuantity(float $quantity): string
    {
        $formatted = number_format($quantity, 2, ',', '.');

        return substr($formatted, -3) === ',00' ? substr($formatted, 0, -3) : $formatted;
    }

    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone(self::TIMEZONE));
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false
            && $date->format('Y-m-d') === $value
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }

    private static function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone(self::TIMEZONE));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Tanggal produksi tidak valid.');
        }

        return $date;
    }
}
