<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\OpeningBalance;
use App\Models\Site;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Data\OpeningBalanceData;
use App\Modules\Inventory\InventoryAccess;
use App\Modules\Inventory\OpeningCatalog;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

final class SaveOpeningBalance
{
    public function __construct(private CommandRunner $commands, private Access $access, private InventoryAccess $reads, private AuditWriter $audit, private Clock $clock, private OpeningCatalog $catalog) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $requestKey, array $input, ?string $id = null): array
    {
        $data = OpeningBalanceData::from($input, $id === null, $this->clock);
        $context = new CommandContext($actor->id, 'inventory.opening.save', $requestKey, $data->siteId);
        try {
            return $this->commands->run($context, ['id' => $id, 'data' => $data->payload()], function () use ($actor, $data, $id, $context): array {
                $this->access->authorize($actor, 'opening-balances.manage', $data->siteId);
                $site = Site::query()->lockForUpdate()->findOrFail($data->siteId);
                if (! $site->is_active || $site->opening_status === 'READY_TO_OPERATE') {
                    throw new DomainError('OPENING_NOT_ALLOWED', 'Điểm đã vận hành hoặc đã ngừng dùng; không thể nhập lại tồn đầu.', 409);
                }
                $document = $id === null ? new OpeningBalance : OpeningBalance::query()->lockForUpdate()->findOrFail($id);
                if ($document->exists && $document->site_id !== $data->siteId) {
                    throw new DomainError('OPENING_SITE_IMMUTABLE', 'Không chuyển điểm của chứng từ tồn đầu. Hãy tạo chứng từ riêng tại điểm cần nhập.', 409);
                }
                if ($document->exists && ($document->status !== 'DRAFT' || $document->version !== $data->version)) {
                    throw new DomainError('OPENING_VERSION_CONFLICT', 'Chứng từ đã thay đổi hoặc đã ghi sổ. Hãy đọc lại trước khi lưu.', 409, ['current_version' => $document->version]);
                }
                $this->catalog->assertActiveNewLots($data->lines);
                // Hidden prices must not be silently replaced by a form that cannot read them.
                foreach ($document->draft_lines ?? [] as $line) {
                    if (($line['unit_cost'] ?? null) !== null || ($line['cost_due_date'] ?? null) !== null) {
                        $this->access->authorize($actor, 'costs.view', $data->siteId);
                    }
                }
                // Deleting a priced line or clearing its value is also a price edit.
                // Compare by lot rather than row order so changing quantity, notes
                // or a condition does not require permission to change an unchanged price.
                if ($this->costs(array_values($document->draft_lines ?? [])) !== $this->costs($data->lines)) {
                    $this->access->authorize($actor, 'costs.manage', $data->siteId);
                }
                $document->forceFill(['code' => $data->code, 'site_id' => $data->siteId, 'opening_at' => $data->openingAt,
                    'status' => 'DRAFT', 'total_qty' => $data->totalQty, 'counted_total_qty' => $data->countedTotalQty,
                    'count_confirmed' => $data->countConfirmed, 'draft_lines' => $data->lines, 'notes' => $data->notes,
                    'version' => $document->exists ? $document->version + 1 : 1, 'created_by' => $document->created_by ?? $actor->id])->save();
                if ($site->opening_status === 'NOT_READY') {
                    $site->forceFill(['opening_status' => 'OPENING_IN_PROGRESS', 'version' => $site->version + 1])->save();
                }
                $result = ['document_id' => $document->id, 'status' => $document->status, 'version' => $document->version, 'total_qty' => $document->total_qty];
                $this->audit->record($context, 'inventory.opening.draft_saved', after: $result, documentId: $document->id);

                return $result;
            }, function (array $result) use ($actor): void {
                $this->reads->opening($actor, OpeningBalance::query()->whereKey($result['document_id'])->firstOrFail());
            });
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062 && str_contains($exception->getMessage(), 'opening_balances_code_unique')) {
                throw ValidationException::withMessages(['code' => 'Mã chứng từ đã tồn tại.']);
            }
            throw $exception;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, array{unit_cost: mixed, cost_due_date: mixed}>
     */
    private function costs(array $lines): array
    {
        $costs = [];
        foreach ($lines as $line) {
            $cost = $line['unit_cost'] ?? null;
            $due = $line['cost_due_date'] ?? null;
            if (($line['lot_id'] ?? null) === null && ($cost !== null || $due !== null)) {
                $costs[$line['lot_code']] = ['unit_cost' => $cost, 'cost_due_date' => $due];
            }
        }
        ksort($costs);

        return $costs;
    }
}
