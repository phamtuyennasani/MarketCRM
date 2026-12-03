<?php

namespace App\Modules\Shifts;

use App\Models\BusinessPeriod;
use App\Models\Shift;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Modules\Payments\Contracts\ShiftModePolicy;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ShiftCommands
{
    public function __construct(private CommandRunner $runner, private CalendarLocks $locks, private PeriodPolicy $periodPolicy, private ShiftPolicy $shiftPolicy, private AuditWriter $audit, private Clock $clock, private ShiftModePolicy $modes, private ShiftCashOpening $cashOpening) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(User $actor, string $key, array $data): array
    {
        $values = $this->validate($data, [
            'code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9_-]+$/D'],
            'label' => ['nullable', 'string', 'max:100'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
        ]);
        if (CarbonImmutable::parse($values['start_date'])->addDay()->format('Y-m-d') !== $values['end_date']) {
            throw ValidationException::withMessages(['end_date' => 'Ngày kết thúc phải là ngày kế tiếp ngày bắt đầu.']);
        }
        $label = CarbonImmutable::parse($values['start_date'])->format('d/m/Y').' → '.CarbonImmutable::parse($values['end_date'])->format('d/m/Y');
        if (isset($values['label']) && $values['label'] !== $label) {
            throw ValidationException::withMessages(['label' => 'Nhãn kỳ phải hiển thị đầy đủ hai ngày: '.$label.'.']);
        }
        $values['label'] = $label;
        $context = new CommandContext($actor->id, 'shifts.period.create', $key);

        return $this->runner->run($context, $data, function () use ($actor, $values, $context): array {
            $this->periodPolicy->authorizeManage($actor);
            $sites = $this->locks->acquire();
            if (BusinessPeriod::query()->where('start_date', $values['start_date'])->where('status', '<>', 'CANCELLED')->lockForUpdate()->exists()) {
                throw new DomainError('PERIOD_DATE_EXISTS', 'Ngày bắt đầu đã có kỳ chưa hủy.');
            }
            $code = $values['code'] ?? 'KY-'.str_replace('-', '', $values['start_date']).'-'.strtoupper(substr((string) Str::uuid(), -12));
            if (BusinessPeriod::query()->where('code', $code)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['code' => 'Mã kỳ đã được sử dụng.']);
            }
            $period = BusinessPeriod::query()->create([
                'code' => $code,
                'label' => $values['label'],
                'start_date' => $values['start_date'], 'end_date' => $values['end_date'],
                'timezone' => config('crm.business_timezone'), 'status' => 'DRAFT', 'version' => 1, 'created_by' => $actor->id,
            ]);
            foreach ($sites as $site) {
                $period->participants()->create(['site_id' => $site->id, 'participation_status' => $site->is_active && $site->opening_status === 'READY_TO_OPERATE' ? 'PARTICIPATING' : 'NOT_OPERATING']);
            }
            $this->audit->record($context, 'shifts.period.created', after: $period->only(['code', 'label', 'start_date', 'end_date', 'timezone', 'status', 'version']), documentId: $period->id);

            return $this->periodResult($period);
        }, fn (array $result) => $this->periodPolicy->authorizeView($actor, BusinessPeriod::query()->whereKey($result['document_id'])->firstOrFail()));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function activate(User $actor, string $key, array $data): array
    {
        return $this->periodCommand($actor, $key, 'activate', $data, function (BusinessPeriod $period, CommandContext $context) use ($actor): void {
            $this->requireStatus($period, ['DRAFT']);
            $latest = BusinessPeriod::query()->whereNotNull('activated_at')->orderBy('id')->lockForUpdate()->get()->max(fn (BusinessPeriod $previous) => $previous->start_date->format('Y-m-d'));
            if ($latest !== null && $period->start_date->format('Y-m-d') <= $latest) {
                throw new DomainError('PERIOD_NOT_NEXT', 'Chỉ được kích hoạt kỳ có ngày bắt đầu sau kỳ đã vận hành gần nhất.');
            }
            $active = BusinessPeriod::query()->where('status', 'ACTIVE')->lockForUpdate()->first();
            if ($active) {
                $before = $this->periodResult($active);
                $active->fill(['status' => 'CLOSING', 'version' => $active->version + 1])->save();
                $this->audit->record($context, 'shifts.period.closing', $before, $this->periodResult($active), $active->id);
            }
            $period->fill(['status' => 'ACTIVE', 'activated_by' => $actor->id, 'activated_at' => $this->clock->now()]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function cancel(User $actor, string $key, array $data): array
    {
        return $this->periodCommand($actor, $key, 'cancel', $data, function (BusinessPeriod $period): void {
            $this->requireStatus($period, ['DRAFT']);
            if ($period->shifts()->lockForUpdate()->exists()) {
                throw new DomainError('PERIOD_ALREADY_USED', 'Kỳ đã có ca nên không thể hủy.');
            }
            $period->status = 'CANCELLED';
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function skip(User $actor, string $key, array $data): array
    {
        $values = $this->validate($data, [...$this->periodRules(), 'site_id' => ['required', 'uuid', 'exists:sites,id'], 'reason' => ['required', 'string', 'max:500', 'regex:/\S/u']]);
        $context = new CommandContext($actor->id, 'shifts.period.skip', $key, $values['site_id']);

        return $this->runner->run($context, $data, function () use ($actor, $values, $context): array {
            $this->periodPolicy->authorizeManage($actor);
            $this->locks->acquire([$values['site_id']]);
            $period = BusinessPeriod::query()->lockForUpdate()->whereKey($values['business_period_id'])->firstOrFail();
            $this->version($period, $values['version']);
            $this->requireStatus($period, ['ACTIVE', 'CLOSING']);
            if ($period->shifts()->where('site_id', $values['site_id'])->lockForUpdate()->exists()) {
                throw new DomainError('SITE_ALREADY_HAS_SHIFT', 'Điểm đã có ca trong kỳ, không thể xác nhận nghỉ.');
            }
            $participant = $period->participants()->where('site_id', $values['site_id'])->lockForUpdate()->firstOrFail();
            if ($participant->participation_status === 'SKIPPED') {
                throw new DomainError('SITE_ALREADY_SKIPPED', 'Điểm đã được xác nhận nghỉ trong kỳ.');
            }
            $before = $participant->only(['participation_status', 'skip_reason', 'skipped_by', 'skipped_at']);
            $participant->fill(['participation_status' => 'SKIPPED', 'skip_reason' => trim($values['reason']), 'skipped_by' => $actor->id, 'skipped_at' => $this->clock->now()])->save();
            $period->fill(['version' => $period->version + 1])->save();
            $this->audit->record($context, 'shifts.period.site_skipped', $before, $participant->only(['site_id', 'participation_status', 'skip_reason', 'skipped_by', 'skipped_at']), $period->id);

            return [...$this->periodResult($period), 'site_id' => $participant->site_id, 'participation_status' => 'SKIPPED'];
        }, function (array $result) use ($actor): void {
            $this->periodPolicy->authorizeView($actor, BusinessPeriod::query()->whereKey($result['document_id'])->firstOrFail());
            if (! $this->periodPolicy->manages($actor)) {
                $this->shiftPolicy->authorizeSiteView($actor, $result['site_id']);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function close(User $actor, string $key, array $data): array
    {
        return $this->periodCommand($actor, $key, 'close', $data, function (BusinessPeriod $period) use ($actor): void {
            $this->requireStatus($period, ['ACTIVE', 'CLOSING']);
            // Locking reads see commands committed while we waited for the calendar,
            // even when authorization already established a REPEATABLE READ snapshot.
            $participants = $period->participants()->orderBy('site_id')->lockForUpdate()->get();
            $closedSites = $period->shifts()->orderBy('site_id')->lockForUpdate()->get()->where('status', 'CLOSED')->pluck('site_id');
            $unresolved = $participants->where('participation_status', 'PARTICIPATING')->reject(fn ($participant) => $closedSites->contains($participant->site_id))->pluck('site_id')->all();
            if ($unresolved !== []) {
                throw new DomainError('PERIOD_HAS_UNFINISHED_SITES', 'Còn điểm tham gia chưa chốt ca hoặc xác nhận nghỉ.', 409, ['site_ids' => $unresolved]);
            }
            $period->fill(['status' => 'CLOSED', 'closed_by' => $actor->id, 'closed_at' => $this->clock->now()]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function open(User $actor, string $key, array $data): array
    {
        $this->validate($data, ['business_period_id' => ['required', 'uuid'], 'site_id' => ['required', 'uuid'], 'responsible_user_id' => ['nullable', 'uuid'], 'opening' => ['sometimes', 'array']]);
        $values = $this->cashOpening->canonicalInput($actor, $data);
        Validator::make($values, ['site_id' => ['exists:sites,id']])->validate();
        $context = new CommandContext($actor->id, 'shifts.open', $key, $values['site_id']);

        return $this->runner->run($context, $values, function () use ($actor, $values, $context): array {
            $this->shiftPolicy->authorizeOpen($actor, $values['site_id']);
            $site = $this->locks->acquire([$values['site_id']])->firstOrFail();
            $this->shiftPolicy->authorizeOpen($actor, $site->id);
            $mode = $this->modes->modeForLockedSite($site);
            $this->cashOpening->assertForMode($mode, $values);
            $period = BusinessPeriod::query()->lockForUpdate()->whereKey($values['business_period_id'])->firstOrFail();
            $this->requireStatus($period, ['ACTIVE']);
            if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
                throw new DomainError('SITE_NOT_READY', 'Điểm chưa hoạt động hoặc chưa hoàn tất chốt tồn đầu.');
            }
            if (Shift::query()->where('site_id', $site->id)->whereIn('status', ['OPEN', 'COUNTING'])->lockForUpdate()->exists()) {
                throw new DomainError('SITE_HAS_ACTIVE_SHIFT', 'Điểm đang có ca mở hoặc kiểm kê; cần chốt ca trước.');
            }
            if ($period->shifts()->where('site_id', $site->id)->lockForUpdate()->exists()) {
                throw new DomainError('SITE_PERIOD_ALREADY_USED', 'Điểm chỉ được mở một ca trong mỗi kỳ.');
            }
            $responsibleId = $values['responsible_user_id'] ?? $actor->id;
            if (! User::query()->whereKey($responsibleId)->where('is_active', true)->whereHas('sites', fn ($query) => $query->whereKey($site->id))->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['responsible_user_id' => 'Người chịu trách nhiệm phải đang hoạt động và được phân công đúng điểm.']);
            }
            $participant = $period->participants()->where('site_id', $site->id)->lockForUpdate()->first();
            if ($participant?->participation_status === 'SKIPPED') {
                throw new DomainError('SITE_ALREADY_SKIPPED', 'Điểm đã xác nhận nghỉ nên không thể mở ca trong kỳ.');
            }
            if (! $participant) {
                $period->participants()->create(['site_id' => $site->id, 'participation_status' => 'PARTICIPATING']);
            } elseif ($participant->participation_status === 'NOT_OPERATING') {
                $participant->fill(['participation_status' => 'PARTICIPATING'])->save();
            }
            $this->shiftPolicy->authorizeOpen($actor, $site->id);
            $shift = Shift::query()->create(['site_id' => $site->id, 'business_period_id' => $period->id, 'operating_mode' => $mode, 'status' => 'OPEN', 'responsible_user_id' => $responsibleId, 'opened_by' => $actor->id, 'opened_at' => $this->clock->now(), 'version' => 1]);
            $result = ['document_id' => $shift->id, 'business_period_id' => $period->id, 'site_id' => $site->id, 'status' => $shift->status, 'operating_mode' => $shift->operating_mode, 'version' => $shift->version];
            $cash = $this->cashOpening->opened($actor, $shift, $values, $context);
            if ($cash !== null) {
                $result['cash_session'] = $cash;
            }
            $this->audit->record($context, 'shifts.opened', after: [...$result, 'responsible_user_id' => $responsibleId], documentId: $shift->id);

            return $result;
        }, function (array $result) use ($actor, $context): void {
            $shift = Shift::query()->whereKey($result['document_id'])->firstOrFail();
            $this->shiftPolicy->authorizeView($actor, $shift);
            $this->cashOpening->authorizeResult($actor, $shift, $result, $context);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(BusinessPeriod, CommandContext): void  $mutation
     * @return array<string, mixed>
     */
    private function periodCommand(User $actor, string $key, string $operation, array $data, Closure $mutation): array
    {
        $values = $this->validate($data, $this->periodRules());
        $context = new CommandContext($actor->id, 'shifts.period.'.$operation, $key);

        return $this->runner->run($context, $data, function () use ($actor, $values, $context, $mutation, $operation): array {
            $this->periodPolicy->authorizeManage($actor);
            $this->locks->acquire();
            $period = BusinessPeriod::query()->lockForUpdate()->whereKey($values['business_period_id'])->firstOrFail();
            $this->version($period, $values['version']);
            $before = $this->periodResult($period);
            $mutation($period, $context);
            $period->version++;
            $period->save();
            $this->audit->record($context, 'shifts.period.'.$operation, $before, $this->periodResult($period), $period->id);

            return $this->periodResult($period);
        }, fn (array $result) => $this->periodPolicy->authorizeView($actor, BusinessPeriod::query()->whereKey($result['document_id'])->firstOrFail()));
    }

    /** @return array<string, mixed> */
    private function periodResult(BusinessPeriod $period): array
    {
        return ['document_id' => $period->id, 'status' => $period->status, 'version' => $period->version];
    }

    /** @param list<string> $statuses */
    private function requireStatus(BusinessPeriod $period, array $statuses): void
    {
        if (! in_array($period->status, $statuses, true)) {
            throw new DomainError('PERIOD_STATE_CONFLICT', 'Trạng thái kỳ không cho phép thao tác này.', 409, ['status' => $period->status]);
        }
    }

    private function version(BusinessPeriod $period, mixed $version): void
    {
        if ($period->version !== (int) $version) {
            throw new DomainError('VERSION_CONFLICT', 'Kỳ đã thay đổi. Vui lòng tải lại trước khi thực hiện.', 409, ['version' => $period->version]);
        }
    }

    /** @return array<string, mixed> */
    private function periodRules(): array
    {
        return ['business_period_id' => ['required', 'uuid'], 'version' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
                $fail('Phiên bản phải là số nguyên.');
            }
        }, 'integer', 'min:1']];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validate(array $data, array $rules): array
    {
        if (array_diff(array_keys($data), array_keys($rules)) !== []) {
            throw ValidationException::withMessages(['data' => 'Dữ liệu chứa trường không được phép.']);
        }

        return Validator::make($data, $rules)->validate();
    }
}
