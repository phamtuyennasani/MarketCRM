<?php

namespace App\Support\Crm;

final class OfficeChannel
{
    public const FIELD_APP_MESSAGE = 'Thực hiện thao tác này trên ứng dụng Flutter.';

    public static function fieldOnly(): never
    {
        abort(403, self::FIELD_APP_MESSAGE);
    }
}
