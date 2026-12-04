<?php

namespace App\Livewire\Inventory\Opening;

use App\Models\Product;
use App\Models\Supplier;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Inventory\Queries\OpeningQuery;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use App\Support\Http\FormSiteSelection;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    #[Locked]
    public ?string $openingId = null;

    #[Locked]
    public string $requestKey = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public string $failure = '';

    public function mount(?string $opening = null): void
    {
        $this->requestKey = (string) Str::uuid();
        $this->openingId = $opening;
        if ($opening !== null) {
            $entry = app(OpeningQuery::class)->show(auth()->user(), $opening);
            abort_unless($entry['permissions']['edit'], 403, 'Chứng từ cần quyền đọc và sửa đầy đủ thông tin đã lưu.');
            $this->form = array_intersect_key($entry, array_flip(['site_id', 'code', 'counted_total_qty', 'count_confirmed', 'notes', 'version']));
            $this->form['opening_local'] = $this->local($entry['opening_at']);
            $this->form['lines'] = [];
            foreach ($entry['lines'] as $line) {
                $row = array_intersect_key($line, array_flip(['lot_id', 'lot_code', 'product_id', 'supplier_id', 'condition', 'qty', 'fifo_estimation_reason', 'unit_cost', 'cost_due_date', 'notes']));
                $row['kind'] = ($line['lot_id'] ?? null) ? 'shared' : 'new';
                $row['origin_local'] = isset($line['origin_received_at']) ? $this->local($line['origin_received_at']) : '';
                $row['fifo_local'] = isset($line['fifo_at']) ? $this->local($line['fifo_at']) : '';
                $this->form['lines'][] = $row;
            }
        } else {
            $siteId = FormSiteSelection::resolve(FormSiteSelection::sites(auth()->user(), ['opening-balances.manage']));
            $this->form = ['site_id' => $siteId, 'code' => 'TD-'.strtoupper(substr((string) Str::uuid(), -12)), 'opening_local' => app(Clock::class)->now()->setTimezone(new DateTimeZone(config('crm.business_timezone')))->format('Y-m-d\TH:i:s'), 'lines' => [], 'counted_total_qty' => '', 'count_confirmed' => false, 'notes' => ''];
            abort_unless(app(Access::class)->sites(auth()->user())->contains(fn ($site) => app(Access::class)->allows(auth()->user(), 'opening-balances.manage', $site->id)), 403);
        }
    }

    public function addLine(): void
    {
        $this->form['lines'][] = ['kind' => 'new', 'lot_id' => '', 'lot_code' => '', 'product_id' => '', 'supplier_id' => '', 'condition' => 'SELLABLE', 'qty' => '', 'origin_local' => '', 'fifo_local' => '', 'fifo_estimation_reason' => '', 'unit_cost' => '', 'cost_due_date' => '', 'notes' => ''];
    }

    public function removeLine(int $index): void
    {
        unset($this->form['lines'][$index]);
        $this->form['lines'] = array_values($this->form['lines']);
    }

    public function zeroOpening(): void
    {
        $this->form['lines'] = [];
        $this->form['counted_total_qty'] = '0.000';
        $this->form['count_confirmed'] = false;
    }

    public function save(): void
    {
        $this->resetValidation();
        $this->failure = '';
        try {
            $input = array_intersect_key($this->form, array_flip(['site_id', 'code', 'counted_total_qty', 'count_confirmed', 'notes', 'version']));
            $input['opening_at'] = $this->utc($this->form['opening_local'] ?? '', 'opening_local');
            $input['lines'] = [];
            foreach ($this->form['lines'] ?? [] as $index => $line) {
                if (($line['kind'] ?? 'new') === 'shared') {
                    $row = array_intersect_key($line, array_flip(['lot_id', 'condition', 'qty', 'notes']));
                } else {
                    $row = array_intersect_key($line, array_flip(['lot_code', 'product_id', 'supplier_id', 'condition', 'qty', 'fifo_estimation_reason', 'unit_cost', 'cost_due_date', 'notes']));
                    foreach (['origin_local' => 'origin_received_at', 'fifo_local' => 'fifo_at'] as $local => $field) {
                        if (($line[$local] ?? '') !== '') {
                            $row[$field] = $this->utc($line[$local], 'lines.'.$index.'.'.$local);
                        }
                    }
                    foreach (['supplier_id', 'unit_cost', 'cost_due_date'] as $field) {
                        if (($row[$field] ?? null) === '') {
                            $row[$field] = null;
                        }
                    }
                }
                $input['lines'][] = $row;
            }
            $result = app(SaveOpeningBalance::class)->handle(auth()->user(), $this->requestKey, $input, $this->openingId);
            $this->redirectRoute('crm.opening.show', ['opening' => $result['document_id']], navigate: true);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->sites($actor)->filter(fn ($site) => $access->allows($actor, 'opening-balances.manage', $site->id));
        $siteId = $this->form['site_id'] ?? '';
        $canCosts = is_string($siteId) && $access->allows($actor, 'costs.manage', $siteId) && $access->allows($actor, 'costs.view', $siteId);
        $canSuppliers = is_string($siteId) && $access->allows($actor, 'suppliers.view', $siteId);

        return view('livewire.inventory.opening.form', ['sites' => $sites, 'products' => $sites->contains('id', $siteId) ? Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']) : collect(), 'suppliers' => $canSuppliers ? Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']) : collect(), 'sharedLots' => app(OpeningQuery::class)->sharedLots($actor), 'canViewCosts' => is_string($siteId) && $access->allows($actor, 'costs.view', $siteId), 'canCosts' => $canCosts, 'canSuppliers' => $canSuppliers])->layout('layouts::app');
    }

    private function local(string $value): string
    {
        return CarbonImmutable::parse($value)->setTimezone(config('crm.business_timezone'))->format('Y-m-d\TH:i:s');
    }

    private function utc(mixed $value, string $field): string
    {
        if (! is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?\z/D', $value) !== 1) {
            throw ValidationException::withMessages([$field => 'Ngày giờ không hợp lệ.']);
        }
        $format = strlen($value) === 16 ? '!Y-m-d\TH:i' : '!Y-m-d\TH:i:s';
        $date = \DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone(config('crm.business_timezone')));
        $errors = \DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))) {
            throw ValidationException::withMessages([$field => 'Ngày giờ không hợp lệ.']);
        }

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }
}
