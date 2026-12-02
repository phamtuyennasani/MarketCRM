<?php

namespace App\Support\Errors;

final class RequestKeyConflict extends DomainError
{
    public function __construct()
    {
        parent::__construct('REQUEST_KEY_CONFLICT', 'Mã yêu cầu đã được sử dụng với nội dung khác.');
    }
}
