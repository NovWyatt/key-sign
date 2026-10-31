<?php

namespace App\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;

final class Money
{
    private const DIGITS = ['không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];

    /** 12500000 -> "12.500.000 ₫" */
    public static function vnd(int $amount): string
    {
        return number_format($amount, 0, ',', '.').' ₫';
    }

    /** 12500000 -> "Mười hai triệu năm trăm nghìn đồng" (dòng "Bằng chữ" trên chứng từ) */
    public static function words(int $amount): string
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('Số tiền không được âm.');
        }

        return Str::ucfirst($amount === 0 ? 'không' : self::read($amount, leading: true)).' đồng';
    }

    /** $leading: số đứng đầu, nên nhóm đầu tiên không cần đọc "không trăm", "lẻ". */
    private static function read(int $number, bool $leading): string
    {
        if ($number >= 1_000_000_000) {
            $rest = $number % 1_000_000_000;

            return self::read(intdiv($number, 1_000_000_000), $leading).' tỷ'.($rest > 0 ? ' '.self::read($rest, leading: false) : '');
        }

        $parts = [];
        foreach ([[1_000_000, ' triệu'], [1_000, ' nghìn'], [1, '']] as [$unit, $name]) {
            $group = intdiv($number, $unit) % 1000;
            if ($group > 0) {
                $parts[] = self::group($group, full: ! ($leading && $parts === [])).$name;
            }
        }

        return implode(' ', $parts);
    }

    /** Đọc 1..999. $full: nhóm đứng sau một nhóm lớn hơn thì đọc đủ: 5 -> "không trăm lẻ năm". */
    private static function group(int $group, bool $full): string
    {
        [$hundreds, $tens, $units] = [intdiv($group, 100), intdiv($group, 10) % 10, $group % 10];
        $words = [];

        if ($hundreds > 0 || $full) {
            $words[] = self::DIGITS[$hundreds].' trăm';
        }

        if ($tens === 1) {
            $words[] = 'mười';
        } elseif ($tens > 1) {
            $words[] = self::DIGITS[$tens].' mươi';
        } elseif ($units > 0 && $words !== []) {
            $words[] = 'lẻ';
        }

        if ($units > 0) {
            $words[] = match (true) {
                $units === 1 && $tens > 1 => 'mốt',
                $units === 4 && $tens > 1 => 'tư',
                $units === 5 && $tens > 0 => 'lăm',
                default => self::DIGITS[$units],
            };
        }

        return implode(' ', $words);
    }
}
