param(
    [Parameter(Mandatory = $true)][string]$LiteralPath,
    [ValidateSet('Apply', 'Check', 'Reparse', 'ReparseBatch')][string]$Mode = 'Check'
)
$ErrorActionPreference = 'Stop'
# A parent pwsh session may export its own module directory. Windows PowerShell
# must load its matching built-in Security module, not pwsh's duplicate type data.
$env:PSModulePath = Join-Path $PSHOME 'Modules'
try {
    if ($Mode -eq 'ReparseBatch') {
        $paths = ConvertFrom-Json -InputObject ([Console]::In.ReadToEnd())
        $seen = New-Object 'Collections.Generic.HashSet[string]' ([StringComparer]::OrdinalIgnoreCase)
        foreach ($path in $paths) {
            if ($path -isnot [string]) { throw 'Invalid source path list' }
            $cursor = Get-Item -LiteralPath $path -Force
            while ($null -ne $cursor -and $seen.Add($cursor.FullName)) {
                if (($cursor.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) { throw 'Reparse point rejected' }
                if ($cursor -is [IO.FileInfo]) { $cursor = $cursor.Directory } else { $cursor = $cursor.Parent }
            }
        }
        exit 0
    }
    $item = Get-Item -LiteralPath $LiteralPath -Force
    $cursor = $item
    while ($null -ne $cursor) {
        if (($cursor.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) { throw 'Reparse point rejected' }
        if ($cursor -is [IO.FileInfo]) { $cursor = $cursor.Directory } else { $cursor = $cursor.Parent }
    }
    if ($Mode -eq 'Reparse') { exit 0 }
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent().User
    $allowed = @($identity.Value, 'S-1-5-18', 'S-1-5-32-544')
    if ($Mode -eq 'Apply') {
        # Construct a fresh DACL. Removing translated $acl.Access entries can
        # leave an explicit ACE whose normalized mask differs from the wrapper.
        # No inherited/foreign ACE is copied to the new descriptor.
        $acl = if ($item.PSIsContainer) {
            New-Object Security.AccessControl.DirectorySecurity
        } else {
            New-Object Security.AccessControl.FileSecurity
        }
        $acl.SetAccessRuleProtection($true, $false)
        foreach ($sidText in $allowed) {
            $sid = New-Object Security.Principal.SecurityIdentifier($sidText)
            if ($item.PSIsContainer) {
                $rule = New-Object Security.AccessControl.FileSystemAccessRule($sid, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow')
            } else {
                $rule = New-Object Security.AccessControl.FileSystemAccessRule($sid, 'FullControl', 'Allow')
            }
            [void]$acl.AddAccessRule($rule)
        }
        $acl.SetOwner($identity)
        # Persist only the modified owner/DACL through FileSystemSecurity.
        # Set-Acl can request SACL privileges (SeSecurityPrivilege) that this
        # process does not hold; a failed write must not leave foreign access.
        $item.SetAccessControl($acl)
    }
    $acl = Get-Acl -LiteralPath $LiteralPath
    if ($acl.Owner -ne $identity.Value -and $acl.GetOwner([Security.Principal.SecurityIdentifier]).Value -ne $identity.Value) { throw 'Unexpected owner' }
    $present = New-Object 'Collections.Generic.HashSet[string]'
    foreach ($rule in $acl.GetAccessRules($true, $true, [Security.Principal.SecurityIdentifier])) {
        if ($rule.AccessControlType -eq 'Allow' -and $allowed -notcontains $rule.IdentityReference.Value) { throw 'Non-private allow rule' }
        if ($rule.AccessControlType -eq 'Allow') { [void]$present.Add($rule.IdentityReference.Value) }
    }
    if ($Mode -eq 'Apply' -and (-not $acl.AreAccessRulesProtected -or @($allowed | Where-Object { -not $present.Contains($_) }).Count -gt 0)) { throw 'Incomplete private DACL' }
    exit 0
} catch {
    [Console]::Error.WriteLine('Private ACL or reparse check failed.')
    exit 2
}
