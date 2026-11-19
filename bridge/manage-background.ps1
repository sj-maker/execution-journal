param([ValidateSet('Install','Run','Disable','Status')][string]$Mode='Status')
$ErrorActionPreference='Stop'
try {
    $journalRoot=[IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
    $sha=[Security.Cryptography.SHA256]::Create()
    $suffix=([BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($journalRoot)))).Replace('-','').Substring(0,10)
    $taskName='ExecutionJournal-MT5-'+$suffix
    $description='Execution Journal read-only MT5 sync: '+$journalRoot
    $existing=Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
    if($existing -and $existing.Description -ne $description){throw 'Task identity conflict'}
    if($Mode -eq 'Install') {
        $profile=Get-Content -LiteralPath (Join-Path $PSScriptRoot 'runtime/profile.json') -Raw | ConvertFrom-Json
        $php=$profile.php_executable
        if(!$php){$php='C:\wamp64\bin\php\php8.3.28\php-win.exe'}
        if(!(Test-Path -LiteralPath $php)){throw 'PHP background executable not found'}
        $worker=Join-Path $PSScriptRoot 'sync_worker.php'
        $identity=[Security.Principal.WindowsIdentity]::GetCurrent().Name
        $action=New-ScheduledTaskAction -Execute $php -Argument ('-f "'+$worker+'"') -WorkingDirectory $journalRoot
        $triggers=@((New-ScheduledTaskTrigger -AtLogOn -User $identity),(New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)))
        $settings=New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 3) -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -Hidden
        $principal=New-ScheduledTaskPrincipal -UserId $identity -LogonType Interactive -RunLevel Limited
        Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $triggers -Settings $settings -Principal $principal -Description $description -Force | Out-Null
    } elseif($Mode -eq 'Disable' -and $existing) {
        Disable-ScheduledTask -TaskName $taskName | Out-Null
        Stop-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
    } elseif($Mode -eq 'Run') {
        Start-ScheduledTask -TaskName $taskName
    }
    @{ok=$true;task_name=$taskName;mode=$Mode} | ConvertTo-Json -Compress
} catch {
    @{ok=$false;message='Windows scheduled task configuration failed.'} | ConvertTo-Json -Compress
    exit 1
}
