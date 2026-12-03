param([Parameter(Mandatory = $true)][ValidateRange(1, 2147483647)][int]$ProcessId)
$ErrorActionPreference = 'Stop'
$env:PSModulePath = Join-Path $PSHOME 'Modules'
try {
    $process = Get-CimInstance Win32_Process -Filter "ProcessId=$ProcessId"
    if ($null -eq $process) { exit 3 }
    if ([string]::IsNullOrWhiteSpace($process.ExecutablePath)) { throw 'Unavailable process' }
    [ordered]@{ pid = $process.ProcessId; created = $process.CreationDate.ToUniversalTime().ToString('O'); executable = $process.ExecutablePath; command = $process.CommandLine } | ConvertTo-Json -Compress
    exit 0
} catch {
    [Console]::Error.WriteLine('Owned process identity unavailable.')
    exit 6
}
