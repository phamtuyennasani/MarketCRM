<?php

namespace App\Modules\Catalog;

final class PhoneNumber
{
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone ?? '');
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0084')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '84')) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }
}
