<?php

namespace Tests\Feature\Core\Sales;

use App\Livewire\Sales\Create;
use App\Livewire\Sales\VoidForm;
use App\Support\Crm\OfficeChannel;
use Livewire\Features\SupportReleaseTokens\ReleaseToken;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OfficeSnapshotTest extends SalesTestCase
{
    public function test_signed_preexisting_field_components_are_denied_during_hydration_before_any_method_runs(): void
    {
        $this->actingAs($this->actor);
        foreach ([[Create::class, 'postSale'], [VoidForm::class, 'post']] as [$class, $method]) {
            // Build a valid signed old snapshot without running the new mount guard.
            $component = Livewire::new($class);
            $context = new ComponentContext($component);
            $context->addMemo('children', []);
            $context->addMemo('locale', app()->getLocale());
            $context->addMemo('release', ReleaseToken::generate($component));
            $snapshot = Livewire::snapshot($component, $context);
            try {
                Livewire::update($snapshot, [], [['method' => $method, 'params' => []]]);
                $this->fail('An old field snapshot must not resume on CRM.');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
                $this->assertSame(OfficeChannel::FIELD_APP_MESSAGE, $error->getMessage());
            }
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_corrections', 0);
        $this->assertDatabaseCount('request_results', 0);
    }
}
