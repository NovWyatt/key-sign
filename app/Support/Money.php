<?php

namespace App\Support;

final class Money
{
    /** 12500000 -> "12.500.000 ₫" */
    public static function vnd(int $amount): string
    {
        return number_format($amount, 0, ',', '.').' ₫';
    }
}
