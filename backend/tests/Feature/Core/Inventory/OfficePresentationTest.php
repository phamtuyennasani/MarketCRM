<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Site;
use App\Support\Crm\Presentation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

class OfficePresentationTest extends InventoryPostingTestCase
{
    public function test_native_field_primitives_keep_wire_hooks_and_merge_error_associations(): void
    {
        foreach (['input', 'select', 'textarea'] as $tag) {
            $html = Blade::render('<x-office.'.$tag.' id="field" label="Nội dung" error="Cần kiểm tra" aria-describedby="outside-help" aria-invalid="false" wire:model="form.value" name="value" dusk="control" />');
            $document = new \DOMDocument;
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $control = $document->getElementById('field');
            $this->assertNotNull($control);
            $this->assertSame($tag, $control->tagName);
            $this->assertSame('outside-help field-error', $control->getAttribute('aria-describedby'));
            $this->assertSame('true', $control->getAttribute('aria-invalid'));
            $this->assertSame('form.value', $control->getAttribute('wire:model'));
            $this->assertSame('value', $control->getAttribute('name'));
            $this->assertSame('control', $control->getAttribute('dusk'));
            $this->assertNotNull($document->getElementById('field-error'));
        }
    }

    public function test_server_rollout_switches_the_stock_view_and_exactly_one_presentation_bundle(): void
    {
        $actor = $this->postingActor([Site::factory()->create()], ['stock.view']);
        $this->actingAs($actor);
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $officeCss = $manifest['resources/css/office.css']['file'];
        $legacyCss = $manifest['resources/css/app.css']['file'];

        config(['crm_ui.modules.stock.enabled' => true]);
        $this->get(route('crm.stock.index'))
            ->assertOk()->assertSee('office-app', false)
            ->assertSee($officeCss, false)->assertDontSee($legacyCss, false)
            ->assertSee('Chưa có sản phẩm phù hợp')->assertDontSee('Tồn theo lô');

        config(['crm_ui.modules.stock.enabled' => false]);
        $this->get(route('crm.stock.index'))
            ->assertOk()->assertSee('crm-app', false)
            ->assertSee($legacyCss, false)->assertDontSee($officeCss, false)
            ->assertSee('Tồn theo lô');
    }

    public function test_navigation_only_renders_granted_office_destinations_without_global_site_selection(): void
    {
        $actor = $this->postingActor([Site::factory()->create()], ['stock.view']);
        config(['crm_ui.modules.stock.enabled' => true]);
        $html = $this->actingAs($actor)->get(route('crm.stock.index'))->assertOk()->getContent();
        preg_match('/<nav class="office-navigation"[\s\S]*?<\/nav>/', $html, $navigation);
        $this->assertNotEmpty($navigation);
        $this->assertStringContainsString('Tồn kho', $navigation[0]);
        $this->assertStringNotContainsString('Người dùng', $navigation[0]);
        $this->assertStringNotContainsString('Tiền và công nợ', $navigation[0]);
        $this->assertStringNotContainsString(route('crm.sales.create'), $html);
        preg_match('/<body[\s\S]*?id="crm-main-content"/', $html, $shell);
        $this->assertNotEmpty($shell);
        $this->assertStringNotContainsString('<select', $shell[0]);
        $this->assertStringContainsString('href="#crm-main-content"', $html);
        $this->assertStringContainsString('data-crm-navigation', $html);

        $this->get(route('crm.sales.create'))->assertForbidden();
    }

    public function test_boundary_patterns_cover_named_dynamic_routes_and_ignore_unenabled_modules(): void
    {
        Route::get('/__presentation/{document}/{tab?}', fn () => 'test')->name('test.presentation.show');
        config(['crm_ui.modules' => [
            'test' => ['enabled' => true, 'routes' => ['test.presentation.*']],
            'stock' => ['enabled' => false, 'routes' => ['crm.stock.*']],
        ]]);
        $patterns = Presentation::officePaths();
        $this->assertSame(['^/__presentation/[^/]+(?:/[^/]+)?/?$'], $patterns);
        foreach (['/__presentation/one', '/__presentation/one/history'] as $url) {
            $this->assertSame(1, preg_match('~'.$patterns[0].'~', $url));
        }
        $this->assertSame(0, preg_match('~'.$patterns[0].'~', '/crm/stock'));
        $this->assertSame('livewire.inventory.stock.index', Presentation::view('livewire.inventory.stock.index', 'stock'));
    }
}
