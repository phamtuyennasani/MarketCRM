<?php

declare(strict_types=1);

require dirname(__DIR__, 3).'/backend/vendor/autoload.php';

foreach (['CalculationError', 'ExactMoney', 'CashCountData', 'CashCountCalculator', 'HandoverProgressData', 'HandoverCalculator'] as $class) {
    require __DIR__.'/src/'.$class.'.php';
}
