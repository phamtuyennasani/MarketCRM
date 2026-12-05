<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/** Adapt presentation after command/recovery so immutable result proofs stay unchanged. */
final class PresentOfficeResourceUrls
{
    private const string RESOURCE_PATH = '~\A(?:attachments|receipt-images|sale-return-images|stock-count-images|waste-images|stock-condition-images|report-exports|reports/payments/exports)/[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\z~D';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        // Only server-registered Office routes select this channel. Client URLs,
        // request bodies and headers cannot select or widen the authentication path.
        if (! $request->routeIs('office.v1.*') || ! $response instanceof JsonResponse) {
            return $response;
        }
        $response->setData($this->present($response->getData(), $request));
        $response->headers->remove('Content-Length');

        return $response;
    }

    private function present(mixed $value, Request $request): mixed
    {
        if (! is_array($value) && ! $value instanceof stdClass) {
            return $value;
        }
        $items = $value instanceof stdClass ? get_object_vars($value) : $value;
        foreach ($items as $key => $item) {
            $presented = is_string($item) && in_array($key, ['url', 'image_url', 'download_url'], true)
                ? $this->url($item, $request) : $this->present($item, $request);
            if ($value instanceof stdClass) {
                $value->{$key} = $presented;
            } else {
                $value[$key] = $presented;
            }
        }

        return $value;
    }

    private function url(string $url, Request $request): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['path']) || isset($parts['user']) || isset($parts['pass'])) {
            return $url;
        }
        $offset = 0;
        if (isset($parts['host'])) {
            $scheme = strtolower($parts['scheme'] ?? '');
            if ($scheme !== $request->getScheme()
                || strtolower($parts['host']) !== strtolower($request->getHost())
                || ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)) !== $request->getPort()
                || preg_match('~\Ahttps?://[^/?#]+~i', $url, $authority) !== 1) {
                return $url;
            }
            $offset = strlen($authority[0]);
        } elseif (isset($parts['scheme'])) {
            return $url;
        }
        $base = rtrim($request->getBaseUrl(), '/');
        $prefix = $base.'/api/v1/';
        if (! str_starts_with($parts['path'], $prefix)) {
            // Legacy export metadata stores root-relative URLs even for a
            // subdirectory installation. Present those in the current app mount.
            if (isset($parts['host']) || ! str_starts_with($parts['path'], '/api/v1/')) {
                return $url;
            }
            $prefix = '/api/v1/';
        }
        $resource = substr($parts['path'], strlen($prefix));
        if (preg_match(self::RESOURCE_PATH, $resource) !== 1) {
            return $url;
        }

        return substr_replace($url, $base.'/api/office/v1/'.$resource, $offset, strlen($parts['path']));
    }
}
