<?php

declare(strict_types=1);

require dirname(__DIR__, 3).'/vendor/autoload.php';
$application = require dirname(__DIR__, 3).'/bootstrap/app.php';
echo json_encode(['config' => $application->getCachedConfigPath(), 'packages' => $application->getCachedPackagesPath(),
    'services' => $application->getCachedServicesPath(), 'events' => $application->getCachedEventsPath(), 'routes' => $application->getCachedRoutesPath()], JSON_THROW_ON_ERROR);
