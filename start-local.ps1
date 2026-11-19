param(
    [string]$PhpPath = '',
    [string]$MysqlPath = '',
    [ValidateRange(1024,65535)][int]$Port = 8000,
    [switch]$NoBrowser
)

$ErrorActionPreference = 'Stop'
$journalRoot = $PSScriptRoot
$runtime = Join-Path $journalRoot '.local-runtime'
if (-not (Test-Path -LiteralPath $runtime)) {
    New-Item -ItemType Directory -Path $runtime | Out-Null
}

function Test-LocalPort([int]$Number) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $pending = $client.BeginConnect('127.0.0.1', $Number, $null, $null)
        if (-not $pending.AsyncWaitHandle.WaitOne(200)) { return $false }
        $client.EndConnect($pending)
        return $true
    } catch { return $false } finally { $client.Dispose() }
}

function Wait-LocalPort([int]$Number, [int]$Seconds) {
    $until = [DateTime]::UtcNow.AddSeconds($Seconds)
    while ([DateTime]::UtcNow -lt $until) {
        if (Test-LocalPort $Number) { return }
        Start-Sleep -Milliseconds 250
    }
    throw "Port $Number did not become ready. Check the logs in $runtime."
}

function Find-JournalExecutable([string]$Explicit, [string]$Name, [string[]]$Patterns) {
    if ($Explicit) {
        if (Test-Path -LiteralPath $Explicit -PathType Leaf) { return (Resolve-Path -LiteralPath $Explicit).Path }
        throw "Executable not found: $Explicit"
    }
    foreach ($pattern in $Patterns) {
        $candidate = Get-ChildItem -Path $pattern -File -ErrorAction SilentlyContinue |
            Sort-Object FullName -Descending | Select-Object -First 1
        if ($candidate) { return $candidate.FullName }
    }
    $command = Get-Command $Name -ErrorAction SilentlyContinue
    if ($command) { return $command.Source }
    throw "Cannot find $Name. Install PHP/MySQL or specify its path when running this script."
}

try {
    $php = Find-JournalExecutable $PhpPath 'php.exe' @(
        'C:\wamp64\bin\php\php*\php.exe',
        'C:\laragon\bin\php\php*\php.exe',
        'C:\xampp\php\php.exe'
    )
    $config = Join-Path $journalRoot 'config.php'
    if (-not (Test-Path -LiteralPath $config)) {
        Copy-Item -LiteralPath (Join-Path $journalRoot 'config.example.php') -Destination $config
        Write-Host 'Created private config.php. Set your database details and import setup.sql before first use.'
    }

    $router = Join-Path $journalRoot 'router.php'
    $previewRouter = Join-Path $journalRoot '.preview\router.php'
    $previewData = Join-Path $journalRoot '.preview\mysql'
    # Reuse an existing private local journal; never initialize/reset a database.
    if ((Test-Path -LiteralPath $previewRouter) -and (Test-Path -LiteralPath (Join-Path $previewData 'auto.cnf'))) {
        $router = $previewRouter
        if (-not (Test-LocalPort 33079)) {
            $mysql = Find-JournalExecutable $MysqlPath 'mysqld.exe' @(
                'C:\wamp64\bin\mysql\mysql*\bin\mysqld.exe',
                'C:\laragon\bin\mysql\mysql*\bin\mysqld.exe',
                'C:\xampp\mysql\bin\mysqld.exe'
            )
            $historyFile = Join-Path $previewData 'mysql_upgrade_history'
            if (Test-Path -LiteralPath $historyFile) {
                $history = Get-Content -LiteralPath $historyFile -Raw | ConvertFrom-Json
                $lastVersion = @($history.upgrade_history)[-1].version
                $serverVersion = & $mysql --version
                if ($LASTEXITCODE -ne 0 -or ($lastVersion -and $serverVersion -notmatch ('\b' + [regex]::Escape($lastVersion) + '\b'))) {
                    throw "The saved database uses MySQL $lastVersion. Specify its matching mysqld.exe with -MysqlPath; the database was not started or modified."
                }
            }
            $mysqlBase = Split-Path (Split-Path $mysql -Parent) -Parent
            $mysqlArguments = @(
                '--no-defaults', ('--basedir="{0}"' -f $mysqlBase.Replace('\','/')),
                ('--datadir="{0}"' -f $previewData.Replace('\','/')),
                '--port=33079', '--bind-address=127.0.0.1', '--mysqlx=OFF', '--console'
            )
            $mysqlProcess = Start-Process -FilePath $mysql -ArgumentList $mysqlArguments -WorkingDirectory $journalRoot -WindowStyle Hidden -PassThru `
                -RedirectStandardOutput (Join-Path $runtime 'mysql.out.log') -RedirectStandardError (Join-Path $runtime 'mysql.err.log')
            Wait-LocalPort 33079 30
            Write-Host 'Existing private journal database is running.'
        }
    } else {
        Write-Host 'Using config.php. Keep your configured MySQL service running (WAMP / Laragon / XAMPP).'
    }

    if (-not (Test-LocalPort $Port)) {
        $phpArguments = @('-d', 'upload_max_filesize=16M', '-d', 'post_max_size=20M', '-S', "127.0.0.1:$Port", '-t', ('"{0}"' -f $journalRoot), ('"{0}"' -f $router))
        $phpProcess = Start-Process -FilePath $php -ArgumentList $phpArguments -WorkingDirectory $journalRoot -WindowStyle Hidden -PassThru `
            -RedirectStandardOutput (Join-Path $runtime 'php.out.log') -RedirectStandardError (Join-Path $runtime 'php.err.log')
        Wait-LocalPort $Port 15
    }
    $url = "http://127.0.0.1:$Port/dashboard.php"
    $status = Invoke-RestMethod -Uri "http://127.0.0.1:$Port/api.php?action=dashboard" -TimeoutSec 15
    if (-not $status.ok -or $null -eq $status.trades) { throw 'The dashboard is not ready. Check config.php and the local logs.' }
    Write-Host "Execution Journal is ready: $url"
    Write-Host ('Saved trades: {0}. MT5 background synchronization was not started.' -f @($status.trades).Count)
    if (-not $NoBrowser) { Start-Process -FilePath $url }
} catch {
    Write-Error $_.Exception.Message
    exit 1
}
