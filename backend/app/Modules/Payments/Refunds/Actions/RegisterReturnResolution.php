<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationFacts;
use App\Modules\Payments\Refunds\Notifications\RefundNotifications;
use App\Modules\Payments\Refunds\Services\RefundContexts;
use App\Modules\Payments\Refunds\Services\RefundResultLookup;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;

final class RegisterReturnResolution
{
    public const string OPERATION = RefundCommandResult::REGISTER;

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CommandRunner $commands,
        private RefundContexts $contexts, private ReturnResolutionPosting $posting, private RefundResultLookup $lookup,
        private AuditWriter $audit, private RefundNotifications $notifications) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->runtime->assertFull();
        $request = ReturnRegistrationData::from($input);
        $source = $request->values['source_kind'] === 'RETURN'
            ? SaleReturn::query()->select(['id', 'site_id'])->whereKey($request->values['source_id'])->firstOrFail()
            : SaleCorrection::query()->select(['id', 'site_id'])->whereKey($request->values['source_id'])->where('type', 'VOID')->firstOrFail();
        $this->access->authorize($actor, 'payments.view', $source->site_id);
        $command = new CommandContext($actor->id, self::OPERATION, $requestKey, $source->site_id);

        return $this->commands->run($command, $request->payload(), function () use ($actor, $request, $command): array {
            $context = $this->contexts->registration($actor, $request, true, 'mysql');
            Guard::check($context->source instanceof ReturnRegistrationFacts, 'REFUND_POSTING_CONTEXT');
            $resolution = $this->posting->register($actor, $context->source, $request->values['reason'], $command, $request);
            $result = RefundCommandResult::fromSourceFacts($resolution->attributesToArray(), self::OPERATION);
            $this->audit->record($command, 'payments.return-resolutions.requested', after: $result, documentId: $resolution->id);
            $this->notifications->requested($resolution, $command);

            return $result;
        }, fn (array $result) => $this->lookup->authorizeResult($actor, $command, $result));
    }
}
