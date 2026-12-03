param(
    [string] $Group = 'crm-core',
    [string] $Filter,
    [string] $LogJunit
)

$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$backendPath = Join-Path $projectRoot 'backend'
$phpCommand = if ($env:CRM_PHP_BINARY) { $env:CRM_PHP_BINARY } else { 'php' }
$phpBinary = (Get-Command $phpCommand -ErrorAction Stop).Source

function Invoke-CrmPhp {
    param([string[]] $PhpArguments)
    & $phpBinary @PhpArguments
    if ($LASTEXITCODE -ne 0) {
        throw "PHP command failed with exit code $LASTEXITCODE."
    }
}

function Assert-TestPortAvailable {
    param([int] $Port)
    $portInUse = $false
    $probe = New-Object System.Net.Sockets.TcpClient
    try {
        $probe.Connect('127.0.0.1', $Port)
        $portInUse = $true
    } catch [System.Net.Sockets.SocketException] {
        # A refused loopback connection means the test port is available.
    } finally {
        $probe.Dispose()
    }
    if ($portInUse) { throw "Port $Port is already in use. Stop the previous test process first." }
}

Push-Location $backendPath
$server = $null
try {
    $phpVersion = & $phpBinary -r "echo PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;"
    if ($LASTEXITCODE -ne 0 -or $phpVersion -ne '8.4') {
        throw 'MarketCRM requires PHP 8.4. Set CRM_PHP_BINARY to a compatible PHP executable.'
    }
    if (-not (Test-Path -LiteralPath '.env.browser' -PathType Leaf)) {
        throw 'Create backend/.env.browser with an isolated browser database before running Dusk.'
    }
    Assert-TestPortAvailable -Port 8001
    Assert-TestPortAvailable -Port 9515
    Invoke-CrmPhp -PhpArguments @('artisan', 'config:clear', '--env=browser')
    Invoke-CrmPhp -PhpArguments @('artisan', 'crm:assert-test-database', '--env=browser')

    if ($env:DUSK_CHROMEDRIVER_PATH) {
        if (-not (Test-Path -LiteralPath $env:DUSK_CHROMEDRIVER_PATH -PathType Leaf)) {
            throw 'DUSK_CHROMEDRIVER_PATH must name an executable driver.'
        }
        & $env:DUSK_CHROMEDRIVER_PATH --version
        if ($LASTEXITCODE -ne 0) { throw 'Could not execute ChromeDriver.' }
    } else {
        Invoke-CrmPhp -PhpArguments @('artisan', 'dusk:chrome-driver', '--detect')
    }
    if ($env:CHROME_BINARY -and -not (Test-Path -LiteralPath $env:CHROME_BINARY -PathType Leaf)) {
        throw 'CHROME_BINARY must name an executable browser.'
    }

    $server = Start-Process -FilePath $phpBinary -ArgumentList @('artisan', 'serve', '--env=browser', '--host=127.0.0.1', '--port=8001', '--no-reload') -WorkingDirectory $backendPath -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $backendPath 'storage/logs/browser-server.log') -RedirectStandardError (Join-Path $backendPath 'storage/logs/browser-server-error.log')
    $ready = $false
    for ($attempt = 0; $attempt -lt 50; $attempt++) {
        if ($server.HasExited) { throw 'Browser HTTP server exited. Read backend/storage/logs/browser-server*.log.' }
        try {
            $health = Invoke-WebRequest -Uri 'http://127.0.0.1:8001/api/v1/health' -UseBasicParsing -TimeoutSec 1
            if ($health.StatusCode -eq 200) { $ready = $true; break }
        } catch {
            Start-Sleep -Milliseconds 100
        }
    }
    if (-not $ready) { throw 'Browser HTTP server did not become healthy on port 8001.' }

    $testArguments = @('-d', 'output_buffering=0', 'vendor/bin/phpunit', '--configuration=phpunit.dusk.xml')
    foreach ($testGroup in ($Group -split ',')) {
        $testArguments += "--group=$($testGroup.Trim())"
    }
    if ($Filter) { $testArguments += "--filter=$Filter" }
    if ($LogJunit) { $testArguments += "--log-junit=$LogJunit" }
    Invoke-CrmPhp -PhpArguments $testArguments
} finally {
    if ($server -and -not $server.HasExited) {
        # Artisan owns the built-in HTTP server child. Stop both processes so
        # another browser run cannot accidentally reuse the previous server.
        & taskkill.exe /PID $server.Id /T /F | Out-Null
    }
    Pop-Location
}
