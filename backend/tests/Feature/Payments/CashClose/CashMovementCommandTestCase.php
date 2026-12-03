<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashFundMovement;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\Payments\CashClose\Actions\ConfirmCashFundMovement;
use App\Modules\Payments\CashClose\Actions\CreateCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovement;
use App\Modules\Payments\CashClose\Actions\PreviewCashFundMovementConfirmation;

abstract class CashMovementCommandTestCase extends CashCloseCommandTestCase
{
    /** @param list<string> $permissions */
    protected function movementActor(array $permissions = ['cash.remit']): User
    {
        $role = Role::factory()->create();
        $role->permissions()->sync(Permission::query()->whereIn('code', $permissions)->pluck('id'));
        $actor = User::factory()->create();
        $actor->roles()->attach($role);
        $actor->sites()->attach($this->site);

        return $actor;
    }

    /** @return array<string,mixed> */
    protected function movementInput(User $recipient, string $amount = '100000'): array
    {
        return ['schema' => 1, 'site_id' => $this->site->id, 'cash_session_id' => $this->checkoutSession->id,
            'expected_shift_id' => $this->shift, 'expected_cash_version' => $this->checkoutSession->fresh()->version,
            'recipient_id' => $recipient->id, 'amount' => $amount, 'reason' => 'Đã kiểm đếm và lập khoản chờ nộp tiền giữa ca.'];
    }

    protected function createMovement(User $recipient, string $amount = '100000', string $key = 'movement-create'): CashFundMovement
    {
        $input = $this->movementInput($recipient, $amount);
        $preview = app(PreviewCashFundMovement::class)->handle($this->actor, $input);
        $result = app(CreateCashFundMovement::class)->handle($this->actor, $key, [...$input, 'preview_token' => $preview['preview_token']]);

        return CashFundMovement::query()->whereKey($result['document_id'])->firstOrFail();
    }

    /** @return array<string,mixed> */
    protected function movementConfirmation(CashFundMovement $movement, string $actual = '100000', bool $partial = false): array
    {
        return ['schema' => 1, 'movement_id' => $movement->id, 'expected_version' => 1, 'expected_shift_id' => $this->shift,
            'actual_amount' => $actual, 'remainder_not_delivered' => $partial, 'reason' => 'Người nhận đã kiểm đếm số tiền thực nhận; phần dư xác nhận chưa giao.'];
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    protected function confirmMovement(User $recipient, array $input, string $key = 'movement-confirm'): array
    {
        $preview = app(PreviewCashFundMovementConfirmation::class)->handle($recipient, $input);

        return app(ConfirmCashFundMovement::class)->handle($recipient, $key, [...$input, 'preview_token' => $preview['preview_token']]);
    }
}
