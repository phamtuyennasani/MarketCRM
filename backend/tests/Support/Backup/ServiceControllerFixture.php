<?php

declare(strict_types=1);

// Standalone cooperative controller used only by the no-database Unit proof.
$stateIndex = array_search('--state', $argv, true);
$actionIndex = array_search('--action', $argv, true);
if ($stateIndex === false || $actionIndex === false || ($argv[$actionIndex + 1] ?? null) !== 'resume') {
    exit(2);
}
$path = $argv[$stateIndex + 1];
$state = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
$state['admission_closed'] = false;
file_put_contents($path, json_encode($state, JSON_THROW_ON_ERROR), LOCK_EX);
file_put_contents($path.'.resume-count', '1', FILE_APPEND | LOCK_EX);
echo json_encode(['status' => 'PASS', 'owner_id' => $state['owner_id']], JSON_THROW_ON_ERROR);
