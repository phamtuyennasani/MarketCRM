<?php

namespace App\Support\Errors;

final class RequestInProgress extends DomainError
{
    public function __construct(string $operation, string $requestKey)
    {
        parent::__construct('REQUEST_IN_PROGRESS', 'Yêu cầu đang được xử lý. Hãy tra lại bằng cùng mã yêu cầu.', 202, [
            'operation' => $operation,
            'request_key' => $requestKey,
            'retry_after' => 1,
        ]);
    }
}
