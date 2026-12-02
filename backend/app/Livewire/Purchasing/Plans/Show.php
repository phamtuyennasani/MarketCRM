<?php

namespace App\Livewire\Purchasing\Plans;

use App\Livewire\Shifts\HandlesCommandFailure;
use App\Modules\Purchasing\PurchasePlanCommands;
use App\Modules\Purchasing\Queries\PurchasePlanQuery;
use App\Support\Clock\BusinessCalendar;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class Show extends Component
{
    use HandlesCommandFailure;

    #[Locked]
    public string $planId;

    #[Locked]
    public string $siteId;

    #[Locked]
    public string $operation = '';

    #[Locked]
    public string $requestKey = '';

    #[Locked]
    public int $expectedVersion = 0;

    #[Locked]
    public bool $pending = false;

    /** @var array<string, mixed> */
    #[Locked]
    public array $lastInput = [];

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(string $plan): void
    {
        $entry = app(PurchasePlanQuery::class)->show(auth()->user(), $plan);
        $this->planId = $entry['id'];
        $this->siteId = $entry['site_id'];
    }

    public function prepare(string $operation): void
    {
        abort_if($this->pending, 409, 'Cần xác định kết quả trước khi chuẩn bị thao tác khác.');
        abort_unless(in_array($operation, ['send', 'copy', 'cancel', 'close_short'], true), 404);
        $entry = app(PurchasePlanQuery::class)->show(auth()->user(), $this->planId);
        abort_unless($entry['permissions'][$operation], 403);
        if ($this->operation === $operation) {
            return;
        }
        $this->operation = $operation;
        $this->requestKey = (string) Str::uuid();
        $this->lastInput = [];
        $this->expectedVersion = $entry['version'];
        $this->form = $operation === 'copy' ? ['code' => 'DK-'.strtoupper(substr((string) Str::uuid(), -12)), 'expected_date' => app(BusinessCalendar::class)->today()] : ['reason' => ''];
        $this->resetValidation();
        $this->failure = '';
        $this->notice = '';
    }

    public function confirm(): void
    {
        abort_unless(in_array($this->operation, ['send', 'copy', 'cancel', 'close_short'], true), 422);
        if (! $this->pending) {
            $this->lastInput = $this->commandInput();
        }
        $this->pending = true;
        $this->resetValidation();
        $this->failure = '';
        try {
            $commands = app(PurchasePlanCommands::class);
            $actor = auth()->user();
            $result = match ($this->operation) {
                'send' => $commands->send($actor, $this->planId, $this->requestKey, $this->lastInput),
                'cancel' => $commands->cancel($actor, $this->planId, $this->requestKey, $this->lastInput),
                'close_short' => $commands->closeShort($actor, $this->planId, $this->requestKey, $this->lastInput),
                default => $commands->copy($actor, $this->planId, $this->requestKey, $this->lastInput),
            };
            $this->acceptResult($result);
        } catch (ValidationException $exception) {
            $this->pending = false;
            $this->dispatch('crm-command-resolved', source: $this->getId());
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            $this->pending = $exception instanceof RequestInProgress || $exception->errorCode === 'REQUEST_KEY_CONFLICT';
            if (! $this->pending) {
                $this->dispatch('crm-command-resolved', source: $this->getId());
            }
            $this->failure = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa xác định được kết quả. Giữ nguyên thao tác để tra kết quả hoặc thử lại cùng yêu cầu.';
        }
    }

    public function lookupResult(): void
    {
        abort_unless(in_array($this->operation, ['send', 'copy', 'cancel', 'close_short'], true), 422);
        if ($this->lastInput === []) {
            $this->lastInput = $this->commandInput();
        }
        $this->pending = true;
        $this->failure = '';
        try {
            $result = app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => 'purchasing.purchase-plan.'.str_replace('_', '-', $this->operation),
                'request_key' => $this->requestKey, 'site_id' => $this->siteId]);
            $this->acceptResult($result);
        } catch (DomainError $exception) {
            $this->failure = $exception->errorCode === 'REQUEST_RESULT_NOT_FOUND' ? 'Chưa tìm thấy kết quả. Giữ nguyên thao tác và thử lại cùng yêu cầu.' : $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->failure = 'Chưa tra được kết quả. Thao tác và mã yêu cầu vẫn được giữ.';
        }
    }

    public function reloadForReview(): void
    {
        abort_if($this->pending, 409, 'Cần xác định kết quả cũ trước khi đọc lại.');
        $operation = $this->operation;
        $this->operation = '';
        $this->prepare($operation);
        $this->notice = 'Đã đọc lại phiên bản mới. Kiểm tra lại nội dung trước khi xác nhận.';
    }

    /** @return array<string, mixed> */
    private function commandInput(): array
    {
        $input = ['site_id' => $this->siteId, 'version' => $this->expectedVersion];

        return match ($this->operation) {
            'cancel', 'close_short' => [...$input, 'reason' => $this->form['reason'] ?? ''],
            'copy' => [...$input, 'code' => $this->form['code'] ?? '', 'expected_date' => $this->form['expected_date'] ?? ''],
            default => $input,
        };
    }

    /** @param array<string, mixed> $result */
    private function acceptResult(array $result): void
    {
        $this->pending = false;
        $this->dispatch('crm-command-resolved', source: $this->getId());
        if ($this->operation === 'copy') {
            $this->redirectRoute('crm.purchase-plans.show', ['plan' => $result['document_id']], navigate: true);
        } else {
            $this->notice = match ($this->operation) {
                'send' => 'Đã gửi phiếu dự kiến cho điểm nhận.', 'cancel' => 'Đã hủy phiếu và giữ lịch sử.', default => 'Đã đóng phần còn chờ nhận.'
            };
            $this->operation = '';
            $this->requestKey = '';
            $this->lastInput = [];
        }
    }

    public function cancelForm(): void
    {
        abort_if($this->pending, 409, 'Cần tra kết quả trước khi đóng thao tác.');
        $this->operation = '';
        $this->requestKey = '';
        $this->lastInput = [];
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.purchasing.plans.show', ['entry' => app(PurchasePlanQuery::class)->show(auth()->user(), $this->planId)])->layout('layouts::app');
    }
}
