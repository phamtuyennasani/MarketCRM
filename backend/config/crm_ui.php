<?php

return [
    // Server-owned rollout. A route and its view always change together.
    'modules' => [
        'stock' => [
            'enabled' => env('CRM_UI_OFFICE_STOCK', false),
            'routes' => ['crm.stock.index'],
        ],
    ],
];
