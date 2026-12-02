<?php

namespace App\Support\Errors;

final class CommandRetryExhausted extends DomainError
{
    public function __construct()
    {
        parent::__construct('COMMAND_RETRY_EXHAUSTED', 'Hệ thống đang bận. Hãy thử lại bằng cùng mã yêu cầu.', 503);
    }
}
