<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiResponse
{
    /** @param array<string, mixed> $result */
    public static function command(CommandContext $context, array $result): JsonResponse
    {
        return response()->json([
            ...$result,
            'operation' => $context->operation,
            'request_key' => $context->requestKey,
            'site_id' => $context->siteId,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<string, mixed>  $filters  Resolved, authorized filters used by the query.
     * @param  array<string, mixed>|null  $permissions
     */
    public static function paginated(
        array $data,
        int $total,
        PageParameters $parameters,
        array $filters = [],
        ?DateTimeImmutable $asOf = null,
        ?array $permissions = null,
        ?bool $complete = null,
    ): JsonResponse {
        if ($total < 0) {
            throw new InvalidArgumentException('Pagination total cannot be negative.');
        }

        $instant = $asOf ?? app(Clock::class)->now();
        $payload = [
            'data' => array_values($data),
            'pagination' => [
                'page' => $parameters->page,
                'per_page' => $parameters->perPage,
                'total' => $total,
                'last_page' => max(1, intdiv($total, $parameters->perPage) + ($total % $parameters->perPage === 0 ? 0 : 1)),
            ],
            'filters' => $filters,
            'as_of' => $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
        ];

        if ($permissions !== null) {
            $payload['permissions'] = $permissions;
        }
        if ($complete !== null) {
            $payload['complete'] = $complete;
        }

        return response()->json($payload);
    }

    public static function exception(Throwable $exception, Request $request): JsonResponse
    {
        $status = 500;
        $code = 'INTERNAL_SERVER_ERROR';
        $message = 'Hệ thống gặp lỗi. Vui lòng thử lại sau.';
        $details = [];
        $headers = [];
        $extra = [];

        if ($exception instanceof DomainError) {
            $status = $exception->httpStatus;
            $code = $exception->errorCode;
            $message = $exception->getMessage();
            $details = $exception->details;
            if ($exception instanceof RequestInProgress) {
                $extra = $details;
                $headers['Retry-After'] = (string) $details['retry_after'];
            }
        } elseif ($exception instanceof ValidationException) {
            $status = 422;
            $code = 'VALIDATION_ERROR';
            $message = 'Dữ liệu không hợp lệ. Vui lòng kiểm tra các trường được đánh dấu.';
            $details = ['errors' => $exception->errors()];
        } elseif ($exception instanceof AuthenticationException) {
            $status = 401;
            $code = 'UNAUTHENTICATED';
            $message = 'Vui lòng đăng nhập để tiếp tục.';
        } elseif ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            $headers = $exception->getHeaders();
            [$code, $message] = match ($status) {
                400 => ['BAD_REQUEST', 'Yêu cầu không hợp lệ.'],
                401 => ['UNAUTHENTICATED', 'Vui lòng đăng nhập để tiếp tục.'],
                403 => ['FORBIDDEN', 'Bạn không có quyền thực hiện thao tác này.'],
                404 => ['NOT_FOUND', 'Không tìm thấy tài nguyên yêu cầu.'],
                405 => ['METHOD_NOT_ALLOWED', 'Phương thức yêu cầu không được hỗ trợ.'],
                408 => ['REQUEST_TIMEOUT', 'Yêu cầu đã hết thời gian chờ.'],
                409 => ['CONFLICT', 'Dữ liệu đã thay đổi. Vui lòng tải lại và thử lại.'],
                419 => ['SESSION_EXPIRED', 'Phiên làm việc đã hết hạn. Vui lòng đăng nhập lại.'],
                422 => ['VALIDATION_ERROR', 'Dữ liệu không hợp lệ.'],
                429 => ['RATE_LIMITED', 'Bạn thao tác quá nhanh. Vui lòng thử lại sau.'],
                503 => ['SERVICE_UNAVAILABLE', 'Hệ thống đang bận. Vui lòng thử lại sau.'],
                default => $status >= 500
                    ? ['INTERNAL_SERVER_ERROR', 'Hệ thống gặp lỗi. Vui lòng thử lại sau.']
                    : ['HTTP_ERROR', 'Không thể thực hiện yêu cầu.'],
            };
        }

        $requestId = $request->attributes->get('request_id');
        if (! is_string($requestId) || ! Str::isUuid($requestId)) {
            $requestId = (string) Str::uuid();
            $request->attributes->set('request_id', $requestId);
        }
        $headers['X-Request-ID'] = $requestId;

        return response()->json([
            'code' => $code,
            'message' => $message,
            'details' => $details,
            'request_id' => $requestId,
            ...$extra,
        ], $status, $headers);
    }
}
