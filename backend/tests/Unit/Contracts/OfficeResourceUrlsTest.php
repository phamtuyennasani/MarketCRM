<?php

declare(strict_types=1);

namespace Tests\Unit\Contracts;

use App\Http\Middleware\PresentOfficeResourceUrls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class OfficeResourceUrlsTest extends TestCase
{
    private const string ID = '10000000-0000-4000-8000-000000000001';

    #[DataProvider('resources')]
    public function test_known_image_and_csv_urls_are_presented_after_the_immutable_payload_without_changing_input_or_empty_objects(string $segment): void
    {
        $url = 'https://crm.test/api/v1/'.$segment.'/'.self::ID.'?site_id=abc&format=raw#preview';
        $request = $this->request();
        $request->query->set('url', $url);
        $payload = ['data' => [['url' => $url, 'image_url' => $url, 'download_url' => $url, 'notes' => $url]], 'empty' => new stdClass];
        $snapshot = json_encode($payload, JSON_THROW_ON_ERROR);
        $response = (new PresentOfficeResourceUrls)->handle($request, static fn () => new JsonResponse($payload));
        $expected = str_replace('/api/v1/', '/api/office/v1/', $url);
        $data = $response->getData();
        $this->assertSame($expected, $data->data[0]->url);
        $this->assertSame($expected, $data->data[0]->image_url);
        $this->assertSame($expected, $data->data[0]->download_url);
        $this->assertSame($url, $data->data[0]->notes);
        $this->assertSame($url, $request->input('url'));
        $this->assertSame($snapshot, json_encode($payload, JSON_THROW_ON_ERROR));
        $this->assertInstanceOf(stdClass::class, $data->empty);
    }

    public static function resources(): array
    {
        return array_map(static fn (string $segment): array => [$segment], [
            'attachments', 'receipt-images', 'sale-return-images', 'stock-count-images', 'waste-images',
            'stock-condition-images', 'report-exports', 'reports/payments/exports',
        ]);
    }

    #[DataProvider('otherUrls')]
    public function test_external_origins_similar_prefixes_and_commands_are_never_rewritten(string $url): void
    {
        $response = (new PresentOfficeResourceUrls)->handle($this->request(), static fn () => new JsonResponse(['url' => $url]));
        $this->assertSame($url, $response->getData()->url);
    }

    public static function otherUrls(): array
    {
        $path = '/api/v1/attachments/'.self::ID;

        return [
            ['https://external.test'.$path], ['http://crm.test'.$path], ['https://crm.test:8443'.$path],
            ['//crm.test'.$path], ['https://user:password@crm.test'.$path],
            ['/api/v10/attachments/'.self::ID], ['/api/v1/sales/'.self::ID],
            [$path.'/download'], ['/api/v1/unknown-images/'.self::ID],
            ['/other'.$path], ['https://crm.test.example'.$path],
        ];
    }

    public function test_relative_urls_preserve_a_subdirectory_mount_query_and_fragment(): void
    {
        $request = $this->request('https://crm.test/market/api/office/v1/products');
        $request->server->set('SCRIPT_NAME', '/market/index.php');
        $request->server->set('SCRIPT_FILENAME', '/var/www/index.php');
        $this->assertSame('/market', $request->getBaseUrl());
        $url = '/market/api/v1/attachments/'.self::ID.'?site_id=abc#image';
        $response = (new PresentOfficeResourceUrls)->handle($request, static fn () => new JsonResponse(['url' => $url]));
        $this->assertSame('/market/api/office/v1/attachments/'.self::ID.'?site_id=abc#image', $response->getData()->url);
        $legacyExport = '/api/v1/report-exports/'.self::ID.'?format=csv#download';
        $response = (new PresentOfficeResourceUrls)->handle($request, static fn () => new JsonResponse(['download_url' => $legacyExport]));
        $this->assertSame('/market/api/office/v1/report-exports/'.self::ID.'?format=csv#download', $response->getData()->download_url);
    }

    public function test_mobile_routes_and_non_json_downloads_remain_unchanged_despite_client_channel_headers(): void
    {
        $request = $this->request();
        $request->setRouteResolver(static fn () => (new Route('GET', 'api/v1/products', []))->name('catalog.products.index'));
        $request->headers->set('X-Office-Channel', 'office.v1.products.index');
        $url = '/api/v1/attachments/'.self::ID;
        $response = (new PresentOfficeResourceUrls)->handle($request, static fn () => new JsonResponse(['url' => $url]));
        $this->assertSame($url, $response->getData()->url);
        $file = new Response('private file bytes');
        $this->assertSame($file, (new PresentOfficeResourceUrls)->handle($this->request(), static fn () => $file));
    }

    private function request(string $url = 'https://crm.test/api/office/v1/products'): Request
    {
        $request = Request::create($url);
        $request->setRouteResolver(static fn () => (new Route('GET', 'api/office/v1/products', []))->name('office.v1.catalog.products.index'));

        return $request;
    }
}
