<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;

/** Server discovery only. A changed set is stale; never add late account locks. */
final class RefundLockIds
{
    public const array LISTS = ['customer_ids', 'account_ids', 'receipt_ids', 'sale_ids', 'resolution_ids', 'obligation_ids', 'cash_session_ids', 'intent_ids'];

    /** @param array<string,mixed> $input
     * @return array{site_id:string,customer_ids:list<string>,account_ids:list<string>,receipt_ids:list<string>,sale_ids:list<string>,resolution_ids:list<string>,obligation_ids:list<string>,cash_session_ids:list<string>,intent_ids:list<string>}
     */
    public static function normalize(array $input): array
    {
        Guard::check(Guard::uuid($input['site_id'] ?? null) && array_diff(array_keys($input), ['site_id', ...self::LISTS]) === [], 'REFUND_LOCK_DISCOVERY');

        return ['site_id' => $input['site_id'],
            'customer_ids' => self::ids($input['customer_ids'] ?? []), 'account_ids' => self::ids($input['account_ids'] ?? []),
            'receipt_ids' => self::ids($input['receipt_ids'] ?? []), 'sale_ids' => self::ids($input['sale_ids'] ?? []),
            'resolution_ids' => self::ids($input['resolution_ids'] ?? []), 'obligation_ids' => self::ids($input['obligation_ids'] ?? []),
            'cash_session_ids' => self::ids($input['cash_session_ids'] ?? []), 'intent_ids' => self::ids($input['intent_ids'] ?? [])];
    }

    /** @param array<string,mixed> ...$sets
     * @return array{site_id:string,customer_ids:list<string>,account_ids:list<string>,receipt_ids:list<string>,sale_ids:list<string>,resolution_ids:list<string>,obligation_ids:list<string>,cash_session_ids:list<string>,intent_ids:list<string>}
     */
    public static function merge(array ...$sets): array
    {
        Guard::check($sets !== [], 'REFUND_LOCK_DISCOVERY');
        $result = self::normalize($sets[0]);
        foreach (array_slice($sets, 1) as $set) {
            $set = self::normalize($set);
            Guard::check($set['site_id'] === $result['site_id'], 'REFUND_LOCK_DISCOVERY');
            foreach (self::LISTS as $field) {
                $result[$field] = [...$result[$field], ...$set[$field]];
            }
        }

        return self::normalize($result);
    }

    /** @return list<string> */
    private static function ids(mixed $input): array
    {
        Guard::check(is_array($input) && array_is_list($input), 'REFUND_LOCK_DISCOVERY');
        $ids = [];
        foreach ($input as $id) {
            Guard::check(Guard::uuid($id), 'REFUND_LOCK_DISCOVERY');
            $ids[] = $id;
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);

        return $ids;
    }
}
