<?php

declare(strict_types=1);

namespace App\Support\Crm;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Present only attachment URLs AFTER immutable native proof; never alter a claim, audit or hash input. */
final readonly class ProductManagementUrls
{
    public function __construct(private Request $request) {}

    /** Mirrors the native Office presenter for attachments only, preserving authority, query and fragment. */
    public function office(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['path']) || isset($parts['user']) || isset($parts['pass'])) {
            return $url;
        }
        $offset = 0;
        if (isset($parts['host'])) {
            $scheme = strtolower($parts['scheme'] ?? '');
            if ($scheme !== $this->request->getScheme() || strtolower($parts['host']) !== strtolower($this->request->getHost())
                || ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)) !== $this->request->getPort()
                || preg_match('~\Ahttps?://[^/?#]+~i', $url, $authority) !== 1) {
                return $url;
            }
            $offset = strlen($authority[0]);
        } elseif (isset($parts['scheme'])) {
            return $url;
        }
        $base = rtrim($this->request->getBaseUrl(), '/');
        $prefix = $base.'/api/v1/';
        if (! str_starts_with($parts['path'], $prefix)) {
            if (isset($parts['host']) || ! str_starts_with($parts['path'], '/api/v1/')) {
                return $url;
            }
            $prefix = '/api/v1/';
        }
        $resource = substr($parts['path'], strlen($prefix));
        if (preg_match('~\Aattachments/[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\z~D', $resource) !== 1) {
            return $url;
        }

        return substr_replace($url, $base.'/api/office/v1/'.$resource, $offset, strlen($parts['path']));
    }

    /**
     * Historical raw proof may name an older HTTP(S) authority or installation mount.
     * This validates only its original PAT attachment identity, NEVER permission to render it.
     * office() separately refuses cross-origin presentation; the UI uses fresh authorized display metadata.
     */
    public function validRawAttachmentUrl(mixed $value, string $attachmentId): bool
    {
        if (! is_string($value) || ! Str::isUuid($attachmentId) || preg_match('/[\x00-\x20\x7f]/', $value) === 1) {
            return false;
        }
        $parts = parse_url($value);
        if (! is_array($parts) || ! isset($parts['path']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['scheme']) || isset($parts['host'])) {
            if (! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
                return false;
            }
        }
        $path = $parts['path'];
        if (preg_match('~\A(?:/[^/?#]+)*/api/v1/attachments/('.preg_quote($attachmentId, '~').')\z~iD', $path) !== 1) {
            return false;
        }
        foreach (explode('/', rawurldecode($path)) as $segment) {
            if ($segment === '.' || $segment === '..' || str_contains($segment, "\0")) {
                return false;
            }
        }

        return true;
    }
}
