<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use InvalidArgumentException;

final class FixtureManifest
{
    public const array PURPOSES = ['PRODUCT_IMAGE', 'GOODS_RECEIPT_IMAGE', 'WASTE_IMAGE', 'STOCK_COUNT_IMAGE', 'STOCK_CONDITION_IMAGE', 'SALE_RETURN_IMAGE'];

    /**
     * @param  array<string,mixed>  $value
     * @return array<string,mixed>
     */
    public static function validate(array $value): array
    {
        $required = ['format_version', 'kind', 'fixture_id', 'clock_now', 'site_ids', 'actors', 'attachments', 'documents', 'expected_inventory', 'frozen', 'replay', 'export', 'valuation', 'notifications', 'crypto'];
        if (array_diff($required, array_keys($value)) !== [] || array_diff(array_keys($value), $required) !== []
            || $value['format_version'] !== 1 || $value['kind'] !== 'B12_APPLICATION_FIXTURE' || ! self::uuid($value['fixture_id'])
            || ! is_string($value['clock_now']) || strtotime($value['clock_now']) === false) {
            throw new InvalidArgumentException('B12 fixture manifest shape invalid.');
        }
        if (! is_array($value['site_ids']) || ! self::uuid($value['site_ids']['source'] ?? null) || ! self::uuid($value['site_ids']['destination'] ?? null)
            || $value['site_ids']['source'] === $value['site_ids']['destination']) {
            throw new InvalidArgumentException('B12 requires two distinct sites.');
        }
        foreach (['replay', 'export', 'valuation', 'notifications', 'crypto'] as $key) {
            if (! is_array($value[$key]) || array_is_list($value[$key])) {
                throw new InvalidArgumentException('B12 fixture proof object missing.');
            }
        }
        foreach (['actors', 'attachments', 'documents', 'expected_inventory', 'frozen'] as $key) {
            if (! is_array($value[$key]) || ! array_is_list($value[$key]) || $value[$key] === []) {
                throw new InvalidArgumentException('B12 fixture list missing.');
            }
        }
        if (count($value['actors']) < 2) {
            throw new InvalidArgumentException('B12 requires two actors.');
        }
        $actors = [];
        foreach ($value['actors'] as $actor) {
            if (! is_array($actor) || ! self::uuid($actor['id'] ?? null) || isset($actors[$actor['id']]) || ! is_string($actor['token_encrypted'] ?? null) || $actor['token_encrypted'] === '') {
                throw new InvalidArgumentException('B12 actor manifest invalid.');
            }
            $actors[$actor['id']] = true;
        }
        $purposes = [];
        $attachmentIds = [];
        foreach ($value['attachments'] as $file) {
            if (! is_array($file) || ! self::uuid($file['id'] ?? null) || isset($attachmentIds[$file['id']]) || ! in_array($file['purpose'] ?? null, self::PURPOSES, true)
                || ! self::sha($file['sha256'] ?? null) || ! is_int($file['size'] ?? null) || $file['size'] <= 0 || ! self::relative($file['path'] ?? null)
                || ! self::apiPath($file['api_path'] ?? null)
                || ! isset($actors[$file['allowed_actor_id'] ?? ''],$actors[$file['denied_actor_id'] ?? '']) || $file['allowed_actor_id'] === $file['denied_actor_id']) {
                throw new InvalidArgumentException('B12 attachment fixture invalid.');
            }
            $attachmentIds[$file['id']] = true;
            $purposes[] = $file['purpose'];
        }
        if (array_diff(self::PURPOSES, $purposes) !== []) {
            throw new InvalidArgumentException('B12 requires every image purpose.');
        }
        foreach ($value['documents'] as $document) {
            if (! is_array($document) || ! self::uuid($document['id'] ?? null) || ! self::apiPath($document['api_path'] ?? null)
                || ! isset($actors[$document['allowed_actor_id'] ?? ''],$actors[$document['denied_actor_id'] ?? ''])
                || $document['allowed_actor_id'] === $document['denied_actor_id']) {
                throw new InvalidArgumentException('B12 document fixture invalid.');
            }
        }
        foreach ($value['expected_inventory'] as $row) {
            if (! is_array($row) || ! self::uuid($row['lot_id'] ?? null) || ! in_array($row['condition'] ?? null, ['SELLABLE', 'HOLD'], true)
                || ! is_string($row['qty'] ?? null) || preg_match('/\\A\\d+\\.\\d{3}\\z/D', $row['qty']) !== 1
                || ! in_array($row['location_type'] ?? null, ['SITE', 'TRANSIT'], true)
                || ($row['location_type'] === 'SITE' ? ! self::uuid($row['site_id'] ?? null) : ($row['site_id'] ?? null) !== null)) {
                throw new InvalidArgumentException('B12 inventory expectation invalid.');
            }
        }
        foreach ($value['frozen'] as $row) {
            if (! is_array($row) || ! in_array($row['table'] ?? null, ['shift_close_snapshots', 'inventory_adjustment_lines'], true)
                || ! self::uuid($row['id'] ?? null) || ! self::sha($row['sha256'] ?? null)) {
                throw new InvalidArgumentException('B12 frozen source reference invalid.');
            }
        }
        if (! self::uuid($value['crypto']['installation_id'] ?? null) || ! self::sha($value['crypto']['fid_hash'] ?? null)
            || ! self::uuid($value['export']['id'] ?? null) || ! self::sha($value['export']['sha256'] ?? null)
            || ! is_int($value['export']['size'] ?? null) || $value['export']['size'] <= 0
            || ! isset($actors[$value['export']['owner_actor_id'] ?? ''], $actors[$value['export']['denied_actor_id'] ?? ''])
            || $value['export']['owner_actor_id'] === $value['export']['denied_actor_id']
            || ! isset($actors[$value['replay']['actor_id'] ?? '']) || ! self::sha($value['replay']['result_sha256'] ?? null)
            || ($value['replay']['operation'] ?? null) !== 'sales.post'
            || ! is_string($value['replay']['request_key'] ?? null) || preg_match('/\A[!-~]{1,128}\z/D', $value['replay']['request_key']) !== 1
            || ! self::uuid($value['replay']['source_document_id'] ?? null)
            || ! is_string($value['replay']['input_encrypted'] ?? null) || $value['replay']['input_encrypted'] === '') {
            throw new InvalidArgumentException('B12 proof references invalid.');
        }
        foreach (['event_ids' => $value['notifications']['event_ids'] ?? null, 'request_ids' => $value['valuation']['request_ids'] ?? null] as $ids) {
            if (! is_array($ids) || ! array_is_list($ids) || $ids === []) {
                throw new InvalidArgumentException('B12 recovery source list invalid.');
            }
            foreach ($ids as $id) {
                if (! self::uuid($id)) {
                    throw new InvalidArgumentException('B12 recovery source ID invalid.');
                }
            }
            if (count($ids) !== count(array_unique($ids))) {
                throw new InvalidArgumentException('B12 duplicate recovery source ID.');
            }
        }
        if (! in_array($value['notifications']['expired_event_id'] ?? null, $value['notifications']['event_ids'], true)
            || ! self::uuid($value['valuation']['lot_id'] ?? null) || ! self::uuid($value['valuation']['current_cost_version_id'] ?? null)) {
            throw new InvalidArgumentException('B12 recovery proof references invalid.');
        }
        foreach (['before', 'v1', 'v2'] as $marker) {
            if (! is_string($value['valuation']['cost_markers'][$marker] ?? null) || strtotime($value['valuation']['cost_markers'][$marker]) === false) {
                throw new InvalidArgumentException('B12 cost marker invalid.');
            }
        }

        return $value;
    }

    public static function relative(mixed $path): bool
    {
        return is_string($path) && $path !== '' && ! str_contains($path, chr(92)) && ! str_contains($path, ':') && ! str_starts_with($path, '/')
            && preg_match('/[\\x00-\\x1f]/', $path) !== 1
            && array_intersect(explode('/', $path), ['.', '..', '']) === [];
    }

    public static function apiPath(mixed $path): bool
    {
        return is_string($path) && str_starts_with($path, '/api/v1/') && ! str_contains($path, '://') && ! str_contains($path, chr(92)) && ! str_contains($path, '..')
            && strpbrk($path, '%?#') === false
            && preg_match('/[\\x00-\\x20]/', $path) !== 1;
    }

    /** @param array<string,mixed> $row */
    public static function digest(array $row): string
    {
        ksort($row, SORT_STRING);

        return hash('sha256', serialize($row));
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/\\A[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}\\z/Di', $value) === 1;
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/\\A[a-f0-9]{64}\\z/D', $value) === 1;
    }
}
