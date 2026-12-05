<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Parser;
use Symfony\Component\Yaml\Yaml;

require_once dirname(__DIR__).'/backend/vendor/autoload.php';

/**
 * Keep Office operation metadata, sharing only payloads that use the same domain
 * controller/query contract. Office authentication, administration and inventory
 * management are deliberately described here instead of inheriting mobile input.
 * Run: php scripts/sync-office-openapi.php [--check]
 */
function officeOpenApiDocument(array $office, array $mobile): array
{
    $shared = static fn (string $name): array => ['$ref' => './openapi.yaml#/components/schemas/'.$name];
    $local = static fn (string $name): array => ['$ref' => '#/components/schemas/'.$name];
    $object = static fn (array $properties, ?array $required = null): array => $properties === [] ? [
        'type' => 'object', 'additionalProperties' => false,
    ] : [
        'type' => 'object', 'properties' => $properties,
        'required' => $required ?? array_keys($properties), 'additionalProperties' => false,
    ];
    $list = static fn (array $items): array => ['type' => 'array', 'items' => $items];
    $nullable = static fn (array $schema): array => ['anyOf' => [$schema, ['type' => 'null']]];
    $string = static fn (?int $max = null): array => $max === null ? ['type' => 'string'] : ['type' => 'string', 'maxLength' => $max];
    $integer = static fn (int $min = 0): array => ['type' => 'integer', 'minimum' => $min];
    $boolean = ['type' => 'boolean'];
    $uuid = $shared('Uuid');
    $time = $shared('Timestamp');
    $qty = $shared('Quantity');
    $money = $shared('Money');
    $price = ['type' => 'string', 'pattern' => '^(0|[1-9][0-9]*)(\.[0-9]{1,4})?$'];
    $quantity = ['type' => 'string', 'pattern' => '^(0|[1-9][0-9]*)(\.[0-9]{1,3})?$'];
    $condition = ['type' => 'string', 'enum' => ['SELLABLE', 'HOLD']];
    $label = $object(['id' => $uuid, 'code' => $string(), 'name' => $string()]);
    $actor = $object(['id' => $uuid, 'name' => $string(), 'username' => $string()]);
    $command = static fn (array $properties, ?array $required = null): array => $object([
        'operation' => $string(), 'request_key' => $shared('RequestKey'), 'site_id' => $nullable($uuid),
        ...$properties,
    ], ['operation', 'request_key', 'site_id', ...($required ?? array_keys($properties))]);
    $input = static fn (array $properties, array $required): array => $object([
        'request_key' => $shared('RequestKey'), ...$properties,
    ], $required);
    $data = static fn (array $schema): array => $object(['data' => $schema]);
    $page = static fn (array $row, array $filters): array => $object([
        'data' => $list($row), 'pagination' => $shared('Pagination'), 'filters' => $filters, 'as_of' => $time,
    ]);
    $query = static fn (string $name, array $schema, bool $required = false): array => [
        'name' => $name, 'in' => 'query', 'required' => $required, 'schema' => $schema,
    ];
    $success = static fn (array $schema): array => [
        'description' => 'Thành công', 'content' => ['application/json' => ['schema' => $schema]],
    ];
    $body = static fn (array $schema): array => [
        'required' => true, 'content' => ['application/json' => ['schema' => $schema]],
    ];

    $schemas = [
        'Uuid' => ['type' => 'string', 'format' => 'uuid'],
        'ErrorEnvelope' => $mobile['components']['schemas']['ErrorEnvelope'] ?? $office['components']['schemas']['ErrorEnvelope'],
    ];
    // Error schemas may refer to the shared component set too.
    $externalize = function (mixed $value) use (&$externalize): mixed {
        if (! is_array($value)) {
            return $value;
        }
        foreach ($value as $key => $item) {
            $value[$key] = $key === '$ref' && is_string($item) && str_starts_with($item, '#/')
                ? './openapi.yaml'.$item : $externalize($item);
        }

        return $value;
    };
    $schemas['ErrorEnvelope'] = $externalize($schemas['ErrorEnvelope']);

    $siteSession = $object([
        'id' => $uuid, 'code' => $string(), 'name' => $string(), 'location_note' => $nullable($string()),
        'opening_status' => $string(), 'ready_at' => $nullable($time), 'is_active' => $boolean,
    ]);
    $schemas['OfficeSession'] = $object([
        'user' => $object([
            'id' => $uuid, 'name' => $string(), 'username' => $string(), 'email' => ['type' => 'string', 'format' => 'email'],
            'is_active' => $boolean, 'single_site_required' => $boolean, 'assigned_site_id' => $nullable($uuid),
        ]),
        'sites' => $list($siteSession),
        'permissions' => $object([
            'global' => $list($string()),
            'sites' => ['type' => 'object', 'additionalProperties' => $list($string())],
        ]),
        'server_time' => $time,
    ]);
    $schemas['OfficeLoginInput'] = $object([
        'username' => ['type' => 'string', 'maxLength' => 64, 'pattern' => '^[a-z0-9][a-z0-9._-]*$'],
        'password' => $string(4096), 'remember' => $boolean,
    ], ['username', 'password']);
    $schemas['OfficePasswordInput'] = $object([
        'current_password' => $string(4096),
        'password' => ['type' => 'string', 'minLength' => 12, 'maxLength' => 255],
        'password_confirmation' => ['type' => 'string', 'minLength' => 12, 'maxLength' => 255],
    ]);

    $permission = $object(['id' => $uuid, 'code' => $string(), 'name' => $string(), 'is_site_scoped' => $boolean]);
    $schemas['OfficePermission'] = $permission;
    $schemas['OfficeSite'] = $object([
        ...$siteSession['properties'], 'users_count' => $integer(), 'version' => $integer(1),
        'created_at' => $nullable($time), 'updated_at' => $nullable($time),
    ]);
    $schemas['OfficeSiteDetail'] = $object([
        ...$schemas['OfficeSite']['properties'],
        'users' => $list($object([
            ...$actor['properties'], 'email' => $string(), 'is_active' => $boolean, 'roles' => $list($label),
        ])),
    ]);
    $schemas['OfficeRole'] = $object([
        ...$label['properties'], 'version' => $integer(1), 'users_count' => $integer(), 'permissions' => $list($permission),
    ]);
    $schemas['OfficeUser'] = $object([
        ...$actor['properties'], 'email' => $string(), 'is_active' => $boolean, 'version' => $integer(1),
        'single_site_required' => $boolean, 'site_id' => $nullable($uuid),
        'sites' => $list($object([...$label['properties'], 'is_active' => $boolean])),
        'roles' => $list($label), 'created_at' => $nullable($time), 'updated_at' => $nullable($time),
    ]);
    $schemas['OfficeUserDetail'] = $object([
        ...$schemas['OfficeUser']['properties'],
        'site_assignment_history' => $list($object([
            'id' => $uuid, 'from_site' => $nullable($label), 'to_site' => $nullable($label),
            'from_site_ids' => $list($uuid), 'to_site_ids' => $list($uuid),
            'changed_by' => $actor, 'changed_at' => $time, 'note' => $nullable($string()),
        ])),
    ]);
    $identityFilters = $object([
        'search' => $string(), 'active' => ['type' => 'string', 'enum' => ['all', '1', '0']],
        'site_id' => $nullable($uuid), 'role_id' => $nullable($uuid),
    ]);
    foreach (['Site', 'User', 'Role'] as $kind) {
        $schemas['Office'.$kind.'Page'] = $page($local('Office'.$kind), $identityFilters);
    }
    $siteProperties = [
        'code' => ['type' => 'string', 'maxLength' => 40, 'pattern' => '^[A-Z0-9_-]+$'],
        'name' => $string(160), 'location_note' => $nullable($string(500)), 'is_active' => $boolean, 'version' => $integer(1),
    ];
    $userProperties = [
        'name' => $string(255), 'username' => ['type' => 'string', 'maxLength' => 64, 'pattern' => '^[a-z0-9][a-z0-9._-]*$'],
        'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 255],
        'password' => $nullable(['type' => 'string', 'minLength' => 12, 'maxLength' => 255]), 'is_active' => $boolean,
        'role_ids' => [...$list($uuid), 'uniqueItems' => true],
        'site_id' => $nullable($uuid), 'site_ids' => [...$list($uuid), 'uniqueItems' => true],
        'site_change_note' => $nullable($string(1000)), 'version' => $integer(1),
    ];
    $roleProperties = [
        'code' => ['type' => 'string', 'maxLength' => 100, 'pattern' => '^[a-z][a-z0-9_.-]*$'],
        'name' => $string(160), 'permission_ids' => [...$list($uuid), 'uniqueItems' => true], 'version' => $integer(1),
    ];
    foreach (['Create', 'Update'] as $mode) {
        $version = $mode === 'Update' ? ['version'] : [];
        $schemas['OfficeSite'.$mode.'Input'] = $input($siteProperties, ['code', 'name', 'is_active', ...$version]);
        $schemas['OfficeRole'.$mode.'Input'] = $input($roleProperties, ['code', 'name', 'permission_ids', ...$version]);
        $schemas['OfficeUser'.$mode.'Input'] = $input($userProperties, [
            'name', 'email', 'is_active', 'role_ids', ...($mode === 'Create' ? ['password'] : []), ...$version,
        ]);
        if ($mode === 'Create') {
            $schemas['OfficeUser'.$mode.'Input']['properties']['password'] = ['type' => 'string', 'minLength' => 12, 'maxLength' => 255];
        }
        $schemas['OfficeUser'.$mode.'Input']['anyOf'] = [['required' => ['site_ids']], ['required' => ['site_id']]];
        $schemas['OfficeUser'.$mode.'Input']['description'] = 'Staff, leader và custom role có quyền thao tác sạp phải có đúng một sạp hiện hành; gửi site_id và site_ids cùng lúc phải nhất quán. Chuyển sạp lưu lịch sử. Username được chuẩn hóa chữ thường; email chữ thường.';
    }
    $schemas['OfficeIdentitySaveResult'] = $command(['document_id' => $uuid, 'version' => $integer(1)]);
    $schemas['OfficeUserSaveResult'] = $command([
        'document_id' => $uuid, 'version' => $integer(1), 'site_ids' => $list($uuid), 'single_site_required' => $boolean,
    ]);

    $receiptCommon = [
        'site_id' => $uuid, 'code' => $nullable(['type' => 'string', 'maxLength' => 60, 'pattern' => '^[A-Za-z0-9][A-Za-z0-9_-]*$']),
        'delivery_ref' => $nullable(['type' => 'string', 'maxLength' => 120, 'pattern' => '^[!-~]{1,120}$']),
        'notes' => $nullable($string(5000)),
    ];
    $lineCommon = [
        'accepted_qty' => [...$quantity, 'not' => ['enum' => ['0', '0.0', '0.00', '0.000']], 'description' => 'Số kg thực nhận lớn hơn 0; tối đa 3 số lẻ.'],
        'condition' => [...$condition, 'default' => 'SELLABLE'], 'unit_cost' => $nullable($price), 'suggested_sale_price' => $nullable($price),
    ];
    $schemas['OfficeDirectReceiptInput'] = $input([
        ...$receiptCommon, 'supplier_id' => $uuid, 'received_date' => $nullable(['type' => 'string', 'format' => 'date']),
        'lines' => [...$list($object([
            'product_id' => $uuid, ...$lineCommon, 'notes' => $nullable($string(1000)),
        ], ['product_id', 'accepted_qty'])), 'minItems' => 1, 'maxItems' => 200],
    ], ['site_id', 'supplier_id', 'lines']);
    $schemas['OfficeReceivePlanInput'] = $input([
        ...$receiptCommon, 'version' => $integer(1),
        'lines' => [...$list($object([
            'purchase_plan_line_id' => $uuid, ...$lineCommon, 'discrepancy_note' => $nullable($string(1000)),
        ], ['purchase_plan_line_id', 'accepted_qty'])), 'minItems' => 1, 'maxItems' => 200],
    ], ['site_id', 'version', 'lines']);
    foreach (['OfficeDirectReceiptInput', 'OfficeReceivePlanInput'] as $name) {
        $schemas[$name]['description'] = 'Lệnh Admin văn phòng không cần ca POS; không nhận expected_shift_id, attachment_ids hoặc timestamp client. Không cho tài khoản thuộc chính sách một sạp dùng kênh này. unit_cost có giá trị cần costs.manage; giá bỏ/null giữ PENDING, 0 là KNOWN zero. delivery_ref chống nhập trùng cùng đợt giao giữa Office và mobile.';
    }
    $receiptResult = [
        'document_id' => $uuid, 'code' => $string(), 'status' => ['const' => 'POSTED'], 'receipt_channel' => ['const' => 'OFFICE'],
        'delivery_ref' => $nullable($string()), 'version' => ['const' => 1], 'total_qty' => $qty,
        'plan_id' => $uuid, 'plan_status' => ['enum' => ['PARTIAL', 'RECEIVED']], 'plan_version' => $integer(1),
        'lot_ids' => $list($uuid), 'stock_event_id' => $uuid, 'shift_id' => ['type' => 'null'],
        'business_period_id' => ['type' => 'null'], 'posted_at' => $time,
    ];
    $schemas['OfficeDirectReceiptResult'] = $command($receiptResult);
    $schemas['OfficeReceivePlanResult'] = $command([...$receiptResult, 'has_discrepancy' => $boolean]);

    $schemas['OfficeLotSalePriceInput'] = $input([
        'site_id' => $uuid, 'suggested_price' => $price, 'reason' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 500],
        'expected_version' => $nullable($integer()),
    ], ['site_id', 'suggested_price', 'reason']);
    $schemas['OfficeLotSalePriceResult'] = $command([
        'document_id' => $uuid, 'type' => ['const' => 'LOT_SALE_PRICE_SUGGESTION'], 'lot_id' => $uuid, 'version' => $integer(1),
        'suggested_price' => $price, 'reason' => $string(), 'changed_by' => $uuid, 'effective_at' => $time,
    ]);
    $adjustmentLine = $object([
        'lot_id' => $uuid, 'condition' => [...$condition, 'default' => 'SELLABLE'], 'qty_delta' => $qty, 'target_qty' => $quantity,
        'expected_qty_before' => $quantity, 'expected_balance_version' => $integer(),
        'source_basis' => $nullable($string(500)), 'notes' => $nullable($string(1000)),
    ], ['lot_id', 'expected_qty_before', 'expected_balance_version']);
    $adjustmentLine['oneOf'] = [
        ['required' => ['qty_delta'], 'not' => ['required' => ['target_qty']]],
        ['required' => ['target_qty'], 'not' => ['required' => ['qty_delta']]],
    ];
    $adjustmentLine['description'] = 'Đúng một qty_delta khác 0 hoặc target_qty không âm. Baseline số lượng VÀ phiên bản bắt buộc lấy từ lần đọc tồn mới nhất; tồn vắng dùng 0/version 0. Tăng tồn cần source_basis; không thay FIFO hoặc điều chuyển sang sạp khác.';
    $schemas['OfficeStockAdjustmentInput'] = $input([
        'site_id' => $uuid, 'code' => $receiptCommon['code'], 'reason_id' => $nullable($uuid),
        'reason_text' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 500],
        'notes' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 5000],
        'reference_adjustment_id' => $nullable($uuid),
        'lines' => [...$list($adjustmentLine), 'minItems' => 1, 'maxItems' => 200],
    ], ['site_id', 'reason_text', 'notes', 'lines']);
    $schemas['OfficeStockAdjustmentResult'] = $command([
        'document_id' => $uuid, 'code' => $string(), 'status' => ['const' => 'POSTED'], 'version' => ['const' => 1],
        'reference_adjustment_id' => $nullable($uuid), 'stock_event_id' => $uuid, 'posted_by' => $uuid, 'posted_at' => $time,
        'lines' => $list($object([
            'lot_id' => $uuid, 'product_id' => $uuid, 'condition' => $condition, 'qty_before' => $qty, 'qty_delta' => $qty,
            'qty_after' => $qty, 'line_no' => $integer(1), 'lot_balance_version_before' => $integer(), 'source_basis' => $nullable($string()), 'notes' => $nullable($string()),
        ])),
    ]);
    $stockSummary = $object(['qty' => $qty, 'sellable_qty' => $qty, 'hold_qty' => $qty]);
    $stockFilters = $object([
        'site_id' => $nullable($uuid), 'site_ids' => $list($uuid), 'product_id' => $nullable($uuid),
        'lot_id' => $nullable($uuid), 'condition' => $nullable($condition), 'as_of' => $nullable($time), 'cost_as_of' => $nullable($time),
    ], ['site_ids']);
    $schemas['OfficeProductStockPage'] = $page($object([
        'site_id' => $uuid, 'product' => $label, ...$stockSummary['properties'], 'updated_at' => $nullable($time),
    ]), $stockFilters);
    $schemas['OfficeProductStockPage']['properties']['summary'] = $stockSummary;
    $schemas['OfficeProductStockPage']['required'][] = 'summary';

    $scopeType = ['type' => 'string', 'enum' => ['ALL_SITES', 'SELECTED_SITES', 'SELECTED_USERS']];
    $schemas['OfficeAnnouncementInput'] = $input([
        'scope_type' => [...$scopeType, 'default' => 'ALL_SITES'],
        'site_ids' => [...$list($uuid), 'maxItems' => 200], 'user_ids' => [...$list($uuid), 'maxItems' => 500],
        'title' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 160],
        'body' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 4000],
        'expires_in_hours' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 168, 'default' => 24],
    ], ['title', 'body']);
    $schemas['OfficeAnnouncementInput']['allOf'] = [
        ['if' => ['properties' => ['scope_type' => ['const' => 'SELECTED_SITES']], 'required' => ['scope_type']], 'then' => ['required' => ['site_ids']]],
        ['if' => ['properties' => ['scope_type' => ['const' => 'SELECTED_USERS']], 'required' => ['scope_type']], 'then' => ['required' => ['user_ids']]],
    ];
    $schemas['OfficeAnnouncement'] = $object([
        'id' => $uuid, 'code' => $string(), 'scope_type' => $scopeType, 'site_ids' => $list($uuid), 'sites' => $list($label),
        'title' => $string(), 'body' => $string(), 'version' => $integer(1), 'created_by' => $actor, 'created_at' => $time,
        'delivery_summary' => $object([
            'event_id' => $nullable($uuid), 'event_status' => $nullable($string()), 'recipient_count' => $integer(),
            'inbox_count' => $integer(), 'read_count' => $integer(), 'push_total' => $integer(), 'push_accepted' => $integer(),
            'push_pending' => $integer(), 'push_failed' => $integer(),
        ]),
    ], ['id', 'code', 'scope_type', 'site_ids', 'sites', 'title', 'body', 'version', 'created_by', 'created_at']);
    $schemas['OfficeAnnouncementPage'] = $page($local('OfficeAnnouncement'), $object([
        'scope_type' => $nullable($scopeType), 'site_id' => $nullable($uuid), 'search' => $nullable($string()),
    ]));
    $schemas['OfficeAnnouncementResult'] = $command([
        'document_id' => $uuid, 'code' => $string(), 'scope_type' => $scopeType, 'site_ids' => $list($uuid),
        'recipient_count' => $integer(), 'event_id' => $uuid, 'title' => $string(), 'body' => $string(),
        'expires_at' => $time, 'created_by' => $uuid, 'created_at' => $time,
    ]);
    $schemas['OfficeRealtimeConfig'] = $data($object([
        'enabled' => $boolean, 'broadcaster' => $string(), 'key' => $nullable($string()), 'ws_host' => $nullable($string()),
        'ws_port' => $nullable($integer()), 'ws_scheme' => $nullable($string()), 'force_tls' => $boolean,
        'auth_endpoint' => ['const' => '/api/office/v1/broadcasting/auth'], 'channel' => $string(),
        'event' => ['const' => 'office.notification.received'],
    ]));
    $schemas['OfficePushStatus'] = $data($object([
        'push_enabled' => $boolean, 'push_driver' => $string(), 'project' => $string(), 'environment' => $string(),
        'fcm_project_id' => $string(), 'credentials_configured' => $boolean, 'dispatch_after_commit' => $boolean,
        'realtime_enabled' => $boolean, 'realtime_broadcaster' => $string(), 'reverb_configured' => $boolean,
        'pending_events' => $integer(), 'pending_deliveries' => $integer(), 'configuration_error_deliveries' => $integer(),
    ]));

    $profileSite = [
        'site_id' => $uuid, 'site_code' => $string(), 'site_name' => $string(), 'account_id' => $nullable($uuid),
        'initialization_status' => $string(), 'version' => $integer(), 'current_debt' => $nullable($money),
        'sales_count' => $integer(), 'returns_count' => $integer(),
    ];
    foreach (['opening_debt_amount', 'sales_amount', 'returns_amount', 'return_debt_cancel_amount', 'return_refund_amount',
        'paid_at_checkout_amount', 'debt_added_amount', 'debt_collection_amount', 'adjustment_amount', 'settlement_correction_amount'] as $field) {
        $profileSite[$field] = $money;
    }
    $profileSummary = ['site_count' => $integer(), 'uninitialized_site_count' => $integer()];
    foreach (['total_opening_debt_amount', 'total_sales_amount', 'total_return_amount', 'total_return_debt_cancel_amount',
        'total_return_refund_amount', 'total_paid_at_checkout_amount', 'total_debt_collection_amount', 'total_adjustment_amount',
        'total_settlement_correction_amount', 'total_current_debt'] as $field) {
        $profileSummary[$field] = $money;
    }
    $ledger = $externalize($mobile['components']['schemas']['ReceivableLedgerRow']);
    // The Office profile uses ReceivableLedgerEnricher, which adds source/actor/site context.
    $ledger['properties'] += [
        'entry_label' => $string(), 'source_code' => $nullable($string()), 'sale_id' => $nullable($uuid),
        'actor_id' => $uuid, 'actor' => $nullable($actor), 'note' => $nullable($string()),
        'site_id' => $uuid, 'site' => $nullable($label),
    ];
    $ledger['required'] = array_keys($ledger['properties']);
    $schemas['OfficeCustomerProfile'] = $data($object([
        'customer' => $object([
            ...$label['properties'], 'type' => $string(), 'phone' => $nullable($string()), 'address' => $nullable($string()),
            'notes' => $nullable($string()), 'is_active' => $boolean,
        ]),
        'summary' => $object($profileSummary), 'sites' => $list($object($profileSite)),
        'ledger' => $object(['total' => $integer(), 'page' => $integer(1), 'per_page' => $integer(1), 'data' => $list($ledger)]),
    ]));

    $normalize = static fn (string $path): string => preg_replace('/\{[^}]+\}/', '{}', $path);
    $mobileOperations = [];
    foreach ($mobile['paths'] as $path => $operations) {
        foreach ($operations as $method => $operation) {
            if (in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                $mobileOperations[$method.' '.$normalize($path)] = [$path, $operation];
            }
        }
    }
    unset($office['paths']['/shifts/{shift}/close'], $office['paths']['/cash-sources']['post']);
    $office['info']['version'] = '1.1.0';
    $office['info']['description'] = 'Laravel REST JSON cho Vue CRM văn phòng. Sanctum session cookie + CSRF: gọi GET /sanctum/csrf-cookie, gửi credentials: include và X-XSRF-TOKEN khi ghi. Không cấp hoặc dùng AuthDevice/PAT. Màn đọc tổng hợp các sạp trong quyền khi bỏ site_id; chi tiết lô/giá lô bắt buộc site_id. Không có lệnh POS, mở/chốt ca hoặc xác nhận nhận nguồn quỹ tại sạp. Admin được nhập kho trực tiếp/nhận kế hoạch và điều chỉnh tồn có baseline. Số lượng và tiền là chuỗi decimal chính xác. Payload dùng chung tham chiếu docs/openapi.yaml; các khác biệt Office có schema riêng. Tái tạo bằng php scripts/sync-office-openapi.php; --check kiểm tra drift.';
    foreach ($office['tags'] as &$tag) {
        if ($tag['name'] === 'PeriodsAndShifts') {
            $tag['description'] = 'Quản lý kỳ kinh doanh toàn chợ và theo dõi ca; không mở/chốt ca từ CRM';
        }
    }
    unset($tag);

    $overrides = [];
    $override = static function (string $method, string $path, array $response, ?array $request = null, ?array $parameters = null) use (&$overrides): void {
        $overrides[$method.' '.$path] = ['response' => $response, 'request' => $request, 'parameters' => $parameters];
    };
    $override('get', '/health', $object(['status' => ['const' => 'ok'], 'channel' => ['const' => 'office']]));
    $override('post', '/auth/login', $local('OfficeSession'), $local('OfficeLoginInput'), []);
    $override('get', '/auth/me', $local('OfficeSession'), null, []);
    $override('put', '/auth/password', $object(['password_updated' => ['const' => true]]), $local('OfficePasswordInput'), []);
    $identityParams = [
        $query('search', $string(200)), $query('active', ['type' => 'string', 'enum' => ['all', '1', '0']]),
        ['$ref' => '#/components/parameters/Page'], ['$ref' => '#/components/parameters/PerPage'],
    ];
    foreach (['sites' => 'Site', 'users' => 'User', 'roles' => 'Role'] as $path => $kind) {
        $parameters = $identityParams;
        if ($kind === 'Role') {
            $parameters = array_values(array_filter($parameters, static fn (array $p): bool => ($p['name'] ?? '') !== 'active'));
        } elseif ($kind === 'User') {
            $parameters[] = $query('site_id', $uuid);
            $parameters[] = $query('role_id', $uuid);
        }
        $override('get', '/'.$path, $local('Office'.$kind.'Page'), null, $parameters);
        $override('post', '/'.$path, $local($kind === 'User' ? 'OfficeUserSaveResult' : 'OfficeIdentitySaveResult'), $local('Office'.$kind.'CreateInput'));
        $id = strtolower($kind);
        $override('get', '/'.$path.'/{'.$id.'}', $data($local('Office'.$kind.($kind === 'Role' ? '' : 'Detail'))));
        $override('put', '/'.$path.'/{'.$id.'}', $local($kind === 'User' ? 'OfficeUserSaveResult' : 'OfficeIdentitySaveResult'), $local('Office'.$kind.'UpdateInput'));
    }
    $override('get', '/permissions', $data($list($local('OfficePermission'))), null, []);
    $override('post', '/goods-receipts/direct', $local('OfficeDirectReceiptResult'), $local('OfficeDirectReceiptInput'));
    $override('post', '/purchase-plans/{plan}/receive', $local('OfficeReceivePlanResult'), $local('OfficeReceivePlanInput'));
    $override('post', '/lots/{lot}/sale-prices', $local('OfficeLotSalePriceResult'), $local('OfficeLotSalePriceInput'));
    $override('post', '/stock-adjustments', $local('OfficeStockAdjustmentResult'), $local('OfficeStockAdjustmentInput'));
    $override('get', '/inventory/products', $local('OfficeProductStockPage'), null, [
        $query('site_id', $uuid), $query('product_id', $uuid), $query('lot_id', $uuid), $query('condition', $condition), $query('as_of', $time), $query('cost_as_of', $time),
        ['$ref' => '#/components/parameters/Page'], ['$ref' => '#/components/parameters/PerPage'],
    ]);
    $override('get', '/customers/{customer}/profile', $local('OfficeCustomerProfile'), null, [
        $query('site_id', $uuid), $query('from_at', $time), $query('to_at', $time),
        ['$ref' => '#/components/parameters/Page'], ['$ref' => '#/components/parameters/PerPage'],
    ]);
    $override('get', '/notifications/announcements', $local('OfficeAnnouncementPage'), null, [
        $query('scope_type', $scopeType), $query('site_id', $uuid), $query('search', $string(100)),
        ['$ref' => '#/components/parameters/Page'], ['$ref' => '#/components/parameters/PerPage'],
    ]);
    $override('post', '/notifications/announcements', $local('OfficeAnnouncementResult'), $local('OfficeAnnouncementInput'));
    $override('get', '/notifications/announcements/{announcement}', $data($local('OfficeAnnouncement')));
    $override('get', '/notifications/realtime-config', $local('OfficeRealtimeConfig'), null, []);
    $override('get', '/notifications/push/status', $local('OfficePushStatus'), null, []);
    $override('post', '/notifications/push/retry-config-errors', $object(['requeued' => $integer()]), $object([], []), []);
    $override('post', '/broadcasting/auth', $object(['auth' => $string()]), $object([
        'socket_id' => ['type' => 'string', 'pattern' => '^[0-9]+\.[0-9]+$'], 'channel_name' => $string(200),
    ]), []);
    foreach (['approve' => ['CashCountVersionInput', 'CashCountApproveResult'], 'return' => ['CashCountReturnInput', 'CashCountReturnResult']] as $verb => [$request, $result]) {
        $override('post', '/cash-counts/{count}/'.$verb, $shared($result), $shared($request));
    }
    $override('post', '/cash-handover-lines/{line}/resolve', $shared('CashHandoverResolveResult'), $shared('CashHandoverResolveInput'));

    $resolveParameter = static function (array $parameter) use ($mobile): array {
        $ref = $parameter['$ref'] ?? '';

        return str_starts_with($ref, './openapi.yaml#/components/parameters/')
            ? $mobile['components']['parameters'][substr($ref, strlen('./openapi.yaml#/components/parameters/'))] : $parameter;
    };
    $flattenShared = function (array $schema) use (&$flattenShared, $mobile, $externalize): array {
        if (isset($schema['$ref'])) {
            $name = substr($schema['$ref'], strrpos($schema['$ref'], '/') + 1);
            $schema = $externalize($mobile['components']['schemas'][$name]);
        }
        foreach ($schema['allOf'] ?? [] as $part) {
            $part = $flattenShared($part);
            $schema['properties'] = array_replace($schema['properties'] ?? [], $part['properties'] ?? []);
            $schema['required'] = array_values(array_unique([...($schema['required'] ?? []), ...($part['required'] ?? [])]));
            $schema['type'] ??= $part['type'] ?? 'object';
        }
        unset($schema['allOf']);

        return $schema;
    };
    // These controllers append the authorized site_ids to ApiResponse::paginated.
    // A mobile filter requiring one site_id would reject the real Office response.
    $aggregatePages = [
        '/inventory/balances', '/inventory/movements', '/inventory/condition-changes', '/waste-documents',
        '/lot-costs', '/stock-adjustments', '/purchase-plans', '/goods-receipts', '/sales', '/returns',
        '/sale-corrections', '/customer-accounts', '/transfers', '/transfer-discrepancies',
    ];
    foreach ($office['paths'] as $path => &$operations) {
        foreach ($operations as $method => &$operation) {
            if (! in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                continue;
            }
            $key = $method.' '.$path;
            $match = $mobileOperations[$method.' '.$normalize($path)] ?? null;
            $override = $overrides[$key] ?? null;
            if ($match === null && $override === null) {
                throw new RuntimeException('Missing explicit Office contract: '.$key);
            }
            $originalPaths = array_values(array_filter($operation['parameters'] ?? [], static fn (array $p): bool => ($p['in'] ?? '') === 'path'));
            if ($match !== null) {
                [$mobilePath, $mobileOperation] = $match;
                $mobilePathParameters = array_values(array_filter($mobileOperation['parameters'] ?? [], static fn (array $p): bool => ($p['in'] ?? '') === 'path'));
                foreach ($originalPaths as $position => &$parameter) {
                    if (isset($mobilePathParameters[$position])) {
                        $name = $parameter['name'];
                        $parameter = $externalize($mobilePathParameters[$position]);
                        $parameter['name'] = $name;
                    }
                }
                unset($parameter);
                $operation['responses'] = $externalize($mobileOperation['responses']);
                if (isset($mobileOperation['requestBody'])) {
                    $operation['requestBody'] = $externalize($mobileOperation['requestBody']);
                } else {
                    unset($operation['requestBody']);
                }
                $parameters = [];
                foreach ($externalize($mobileOperation['parameters'] ?? []) as $parameter) {
                    $resolved = $resolveParameter($parameter);
                    if (($resolved['in'] ?? '') === 'path' || strtolower($resolved['name'] ?? '') === 'x-device-id') {
                        continue;
                    }
                    if (($resolved['in'] ?? '') === 'query' && ($resolved['name'] ?? '') === 'site_id') {
                        $parameter = ['$ref' => '#/components/parameters/OptionalSiteId'];
                    }
                    $parameters[] = $parameter;
                }
                $operation['parameters'] = [...$originalPaths, ...$parameters];
            }
            if ($override !== null) {
                foreach (array_keys($operation['responses']) as $status) {
                    if (in_array((int) $status, [200, 201, 204], true)) {
                        unset($operation['responses'][$status]);
                    }
                }
                $operation['responses'] = [200 => $success($override['response'])] + $operation['responses'];
                if ($override['request'] !== null) {
                    $operation['requestBody'] = $body($override['request']);
                } else {
                    unset($operation['requestBody']);
                }
                if ($override['parameters'] !== null) {
                    $operation['parameters'] = [...$originalPaths, ...$override['parameters']];
                }
            }
            $operation['parameters'] ??= $originalPaths;
            if (in_array($key, ['get /lots/{lot}', 'get /lots/{lot}/costs', 'get /lots/{lot}/sale-prices', 'get /customers/{customer}/opening-receivable'], true)) {
                $operation['parameters'] = array_values(array_filter($operation['parameters'], static fn (array $p): bool => ($p['$ref'] ?? '') !== '#/components/parameters/OptionalSiteId' && ($p['name'] ?? '') !== 'site_id'));
                $operation['parameters'][] = $query('site_id', $uuid, true);
            }
            if ($method === 'get' && in_array($path, $aggregatePages, true)) {
                $sharedPage = $operation['responses'][200]['content']['application/json']['schema'];
                $pageSchema = $flattenShared($sharedPage);
                $filters = $flattenShared($pageSchema['properties']['filters'] ?? ['type' => 'object']);
                $filterProperties = $filters['properties'] ?? [];
                foreach ($operation['parameters'] as $parameter) {
                    $parameter = $externalize($resolveParameter($parameter));
                    if (($parameter['in'] ?? '') === 'query' && ! in_array($parameter['name'], ['page', 'per_page'], true)) {
                        $filterProperties[$parameter['name']] ??= $parameter['schema'];
                    }
                }
                $filterProperties['site_id'] = $nullable($uuid);
                $filterProperties['site_ids'] = $list($uuid);
                $pageSchema['properties']['filters'] = $object($filterProperties, ['site_ids']);
                $name = isset($sharedPage['$ref'])
                    ? 'Office'.substr($sharedPage['$ref'], strrpos($sharedPage['$ref'], '/') + 1)
                    : ucfirst($operation['operationId']).'Response';
                $schemas[$name] = $pageSchema;
                $operation['responses'][200]['content']['application/json']['schema'] = $local($name);
            }
            if ($override !== null && isset($operation['requestBody']) && ! in_array($path, ['/auth/login', '/auth/password', '/broadcasting/auth', '/notifications/push/retry-config-errors'], true)) {
                $hasKey = false;
                foreach ($operation['parameters'] as $parameter) {
                    $hasKey = $hasKey || str_contains($parameter['$ref'] ?? '', '/IdempotencyKey');
                }
                if (! $hasKey && $path !== '/attachments' && ! str_ends_with($path, '/images')) {
                    $operation['parameters'][] = ['$ref' => '#/components/parameters/IdempotencyKey'];
                }
                $operation['responses'][202] = ['$ref' => './openapi.yaml#/components/responses/202'];
                $operation['responses'][503] = ['$ref' => './openapi.yaml#/components/responses/503'];
            }
            $operation['responses'][419] = [
                'description' => 'Phiên/CSRF hết hạn; gọi lại csrf-cookie và đăng nhập khi cần.',
                'content' => ['application/json' => ['schema' => $local('ErrorEnvelope')]],
            ];
            if ($path === '/health') {
                $operation['security'] = [];
            } elseif ($path === '/auth/login') {
                $operation['security'] = [['xsrfHeader' => new stdClass]];
            } elseif ($method !== 'get') {
                $operation['security'] = [['sanctumSpaCookie' => new stdClass, 'xsrfHeader' => new stdClass]];
            }
            if ($operation['parameters'] === []) {
                unset($operation['parameters']);
            }
        }
        unset($operation);
    }
    unset($operations);
    $office['components']['schemas'] = $schemas;
    $office['security'] = [['sanctumSpaCookie' => new stdClass]];
    $office['components']['parameters']['IdempotencyKey'] = [
        'name' => 'Idempotency-Key', 'in' => 'header', 'required' => false,
        'description' => 'Bắt buộc qua header hoặc body.request_key; gửi cả hai phải trùng khớp. Giữ cùng khóa/payload khi retry kết quả chưa xác định.',
        'schema' => $shared('RequestKey'),
    ];

    return $office;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $root = dirname(__DIR__);
    $parser = new Parser(maxAliasesForCollections: 4096);
    $path = $root.'/docs/office-openapi.yaml';
    $document = officeOpenApiDocument($parser->parseFile($path), $parser->parseFile($root.'/docs/openapi.yaml'));
    $yaml = Yaml::dump($document, 40, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE | Yaml::DUMP_OBJECT_AS_MAP);
    if (in_array('--check', $argv, true)) {
        if (file_get_contents($path) !== $yaml) {
            fwrite(STDERR, "Office OpenAPI drift: run php scripts/sync-office-openapi.php\n");
            exit(1);
        }
        echo "Office OpenAPI is synchronized.\n";
    } else {
        file_put_contents($path, $yaml);
        echo "Synchronized Office payload contracts.\n";
    }
}
