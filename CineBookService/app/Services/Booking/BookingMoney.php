<?php

namespace App\Services\Booking;

use Illuminate\Validation\ValidationException;

class BookingMoney
{
    public static function cents(string $amount): int
    {
        if (! preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $amount)) {
            throw ValidationException::withMessages(['price' => 'Giá bán chưa được cấu hình hợp lệ.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $amount), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    public static function format(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
