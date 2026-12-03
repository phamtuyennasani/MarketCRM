$ErrorActionPreference = 'Stop'
$phpCommand = if ($env:CRM_PHP_BINARY) { $env:CRM_PHP_BINARY } else { 'php' }
try {
    $phpBinary = (Get-Command $phpCommand -ErrorAction Stop).Source
    & $phpBinary (Join-Path $PSScriptRoot 'backup-restore-check.php') @args
    exit $LASTEXITCODE
} catch {
    [Console]::Out.WriteLine('{"phase":"preflight","status":"FAILED","exit_code":2,"checks":[{"id":"BR01","status":"FAIL"}]}')
    exit 2
}
