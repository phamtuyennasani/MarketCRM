<?php

declare(strict_types=1);

namespace App\Modules\Cash\Queries;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\CashSource;
use App\Models\CashSourceUse;
use App\Models\User;
use App\Modules\Cash\CashAccess;
use App\Modules\Inventory\Queries\ReadSnapshot;
use Illuminate\Support\Facades\Validator;

final class CashQuery
{
    public function __construct(private CashAccess $access, private ReadSnapshot $snapshots) {}

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $siteIds
     * @return array{data:list<array<string,mixed>>,meta:array{current_page:int,per_page:int,total:int,last_page:int}}
     */
    public function sources(User $actor, array $filters, ?array $siteIds = null): array
    {
        $this->access->assertFull();
        if (isset($filters['unused_only']) && in_array($filters['unused_only'], ['true', 'false'], true)) {
            $filters['unused_only'] = $filters['unused_only'] === 'true';
        }
        $data = Validator::make($filters, ['site_id' => [$siteIds === null ? 'required' : 'nullable', 'uuid'], 'unused_only' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']])->validate();
        $siteIds ??= [$data['site_id']];
        $this->access->authorizeSites($actor, 'cash.view', $siteIds);

        return $this->snapshots->run(function () use ($actor, $data, $siteIds): array {
            $this->access->authorizeSites($actor, 'cash.view', $siteIds);
            $query = CashSource::on('mysql_report')->whereIn('site_id', $siteIds);
            if ($data['unused_only'] ?? false) {
                $query->whereNotIn('id', CashSourceUse::on('mysql_report')->select('cash_source_id'));
            }

            $page = (int) ($data['page'] ?? 1);
            $perPage = (int) ($data['per_page'] ?? 50);
            $total = (clone $query)->count();
            $rows = $query->orderByDesc('confirmed_at')->orderByDesc('id')->forPage($page, $perPage)->get();
            $uses = CashSourceUse::on('mysql_report')->whereIn('cash_source_id', $rows->modelKeys())->get()->keyBy('cash_source_id');

            return ['data' => array_values($rows->map(fn (CashSource $source): array => [...self::sourceResult($source),
                'use' => ($use = $uses->get($source->id)) ? self::useResult($use) : null])->all()),
                'meta' => self::page($page, $perPage, $total)];
        });
    }

    /** @return array<string,mixed> */
    public function source(User $actor, string $sourceId): array
    {
        $this->access->assertFull();

        return $this->snapshots->run(function () use ($actor, $sourceId): array {
            $source = CashSource::on('mysql_report')->whereKey($sourceId)->firstOrFail();
            $this->access->authorize($actor, 'cash.view', $source->site_id);
            $use = CashSourceUse::on('mysql_report')->where('cash_source_id', $source->id)->first();

            return [...self::sourceResult($source), 'use' => $use ? self::useResult($use) : null];
        });
    }

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $siteIds
     * @return array{data:list<array<string,mixed>>,meta:array{current_page:int,per_page:int,total:int,last_page:int}}
     */
    public function sessions(User $actor, array $filters, ?array $siteIds = null): array
    {
        $this->access->assertFull();
        $data = Validator::make($filters, ['site_id' => [$siteIds === null ? 'required' : 'nullable', 'uuid'], 'shift_id' => ['sometimes', 'uuid'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']])->validate();
        $siteIds ??= [$data['site_id']];
        $this->access->authorizeSites($actor, 'cash.view', $siteIds);

        return $this->snapshots->run(function () use ($actor, $data, $siteIds): array {
            $this->access->authorizeSites($actor, 'cash.view', $siteIds);
            $query = CashSession::on('mysql_report')->whereIn('site_id', $siteIds);
            if (isset($data['shift_id'])) {
                $query->where('shift_id', $data['shift_id']);
            }

            $page = (int) ($data['page'] ?? 1);
            $perPage = (int) ($data['per_page'] ?? 50);
            $total = (clone $query)->count();

            return ['data' => array_values($query->orderByDesc('opened_at')->orderByDesc('id')->forPage($page, $perPage)->get()->map(fn (CashSession $session): array => self::sessionResult($session))->all()),
                'meta' => self::page($page, $perPage, $total)];
        });
    }

    /** @return array<string,mixed> */
    public function session(User $actor, string $sessionId): array
    {
        $this->access->assertFull();

        return $this->snapshots->run(function () use ($actor, $sessionId): array {
            $session = CashSession::on('mysql_report')->whereKey($sessionId)->firstOrFail();
            $this->access->authorize($actor, 'cash.view', $session->site_id);

            return [...self::sessionResult($session),
                'uses' => CashSourceUse::on('mysql_report')->where('cash_session_id', $session->id)->orderBy('posted_at')->orderBy('id')->get()->map(fn (CashSourceUse $use): array => self::useResult($use))->all(),
                'events' => CashEvent::on('mysql_report')->where('cash_session_id', $session->id)->orderBy('sequence')->get()->map(fn (CashEvent $event): array => self::eventResult($event))->all(),
            ];
        });
    }

    /** @return array<string,mixed> */
    public static function sourceResult(CashSource $source): array
    {
        return ['document_id' => $source->id, 'type' => 'CASH_SOURCE', 'cash_source_id' => $source->id, 'site_id' => $source->site_id,
            'code' => $source->code, 'source_kind' => $source->source_kind, 'confirmed_amount' => $source->confirmed_amount,
            'giver_id' => $source->giver_id, 'receiver_id' => $source->receiver_id, 'confirmed_by' => $source->confirmed_by,
            'confirmed_at' => $source->confirmed_at->utc()->format('Y-m-d\TH:i:s.u\Z'), 'evidence_note' => $source->evidence_note,
            'status' => $source->status, 'version' => $source->version, 'intended_shift_id' => $source->intended_shift_id,
            'intended_business_period_id' => $source->intended_business_period_id];
    }

    /** @return array<string,mixed> */
    public static function sessionResult(CashSession $session): array
    {
        return ['document_id' => $session->id, 'type' => 'CASH_SESSION', 'cash_session_id' => $session->id, 'site_id' => $session->site_id,
            'shift_id' => $session->shift_id, 'business_period_id' => $session->business_period_id, 'responsible_user_id' => $session->responsible_user_id,
            'state' => $session->state, 'version' => $session->version, 'opening_amount' => $session->opening_amount,
            'posted_balance' => $session->posted_balance, 'last_sequence' => (string) $session->last_sequence,
            'opening_event_id' => $session->opening_event_id, 'opened_by' => $session->opened_by,
            'opened_at' => $session->opened_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** @return array<string,mixed> */
    private static function useResult(CashSourceUse $use): array
    {
        return ['id' => $use->id, 'cash_source_id' => $use->cash_source_id, 'cash_session_id' => $use->cash_session_id,
            'site_id' => $use->site_id, 'shift_id' => $use->shift_id, 'business_period_id' => $use->business_period_id,
            'purpose' => $use->purpose, 'amount' => $use->amount, 'status' => $use->status, 'cash_event_id' => $use->cash_event_id,
            'actor_id' => $use->actor_id, 'posted_at' => $use->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** @return array<string,mixed> */
    private static function eventResult(CashEvent $event): array
    {
        return ['id' => $event->id, 'sequence' => (string) $event->sequence, 'event_type' => $event->event_type, 'signed_amount' => $event->signed_amount,
            'source_type' => $event->source_type, 'source_id' => $event->source_id, 'cash_source_use_id' => $event->cash_source_use_id,
            'actor_id' => $event->actor_id, 'event_at' => $event->event_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'posted_at' => $event->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
    }

    /** @return array{current_page:int,per_page:int,total:int,last_page:int} */
    private static function page(int $page, int $perPage, int $total): array
    {
        return ['current_page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, intdiv($total + $perPage - 1, $perPage))];
    }
}
