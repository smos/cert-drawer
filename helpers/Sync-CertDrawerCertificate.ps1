<#
.SYNOPSIS
    Synchronizes a TLS certificate from Cert Drawer to a Windows Server host and applies role bindings.

.DESCRIPTION
    Idempotent Windows PowerShell 5.1+ deployment script designed for scheduled execution (e.g. Ivanti).
    1. Polls GET /api/v1/certs/{domain}/metadata and checks local certificate store + enabled role bindings.
    2. Exits cleanly (0) without touching services if the target certificate is already installed and bound.
    3. Downloads GET /api/v1/certs/{domain}/bundle?format=pfx only when an update or repair is needed.
    4. Verifies sha256_pfx, validity window (not_before/not_after), and SAN coverage before importing.
    5. Imports into Cert:\LocalMachine\My (using PFX compatibility profile 3DES/SHA-1 for Windows Server 2012 R2 - 2025).
    6. Verifies private key read permissions (CNG and legacy CSP) and applies only enabled role flags (-IIS, -RDS, -ExchangeSmtp).
    7. Shreds temporary PFX files and clears in-memory secrets in a finally block.

    Wildcard domains (e.g. *.example.com) are automatically mapped to wildcard.example.com in the API URL path.

.PARAMETER BaseUrl
    Base HTTPS URL of the Cert Drawer instance (e.g. https://certs.example.internal).

.PARAMETER Domain
    Exact domain name configured in Cert Drawer (e.g. mail.example.com or *.example.com).

.PARAMETER Token
    Scoped API bearer token as a SecureString.

.PARAMETER TokenFile
    Path to a file containing the API bearer token (supports DPAPI Export-Clixml SecureString or ACL-restricted plain text).

.PARAMETER TokenEnvVar
    Name of an environment variable containing the API bearer token.

.PARAMETER IIS
    Update matching IIS HTTPS bindings in WebAdministration.

.PARAMETER RDS
    Update Remote Desktop Services role certificates via Set-RDCertificate.

.PARAMETER RdsRoles
    RDS roles to update when -RDS is specified (default: RDGateway, RDPublishing, RDRedirector).

.PARAMETER RdsConnectionBroker
    RDS Connection Broker FQDN (default: local host FQDN).

.PARAMETER ExchangeSmtp
    Bind certificate to matching Exchange SMTP Receive/Send connectors using TlsCertificateName (<I>$issuer<S>$subject)
    and enable the SMTP service on the certificate.

.PARAMETER ExchangeReceiveConnectors
    Optional list of Exchange Receive Connector identities to update. Defaults to all connectors whose
    current TlsCertificateName or FQDN matches Domain.

.PARAMETER ExchangeSendConnectors
    Optional list of Exchange Send Connector identities to update. Defaults to all connectors whose
    current TlsCertificateName or FQDN matches Domain.

.PARAMETER Exportable
    Import the private key as exportable. Off by default.

.PARAMETER KeyReadAccounts
    Additional Windows accounts/groups granted Read access to the certificate private key.
    Defaults automatically include IIS_IUSRS for -IIS and NT AUTHORITY\NETWORK SERVICE for -RDS / -ExchangeSmtp.

.PARAMETER Force
    Force bundle download, re-import, and role rebinding even if the thumbprint already matches.

.PARAMETER LogPath
    Optional log file path.

.PARAMETER Help
    Display usage information and examples without modifying the system.

.EXAMPLE
    .\Sync-CertDrawerCertificate.ps1 -BaseUrl "https://certs.example.internal" -Domain "web.example.com" `
        -TokenFile "C:\ProgramData\CertDrawer\token.xml" -IIS -WhatIf

.EXAMPLE
    .\Sync-CertDrawerCertificate.ps1 -BaseUrl "https://certs.example.internal" -Domain "rds.example.com" `
        -TokenFile "C:\ProgramData\CertDrawer\token.xml" `
        -RDS -RdsRoles RDGateway,RDPublishing,RDRedirector,RDWebAccess `
        -RdsConnectionBroker "rdcb01.example.internal" `
        -LogPath "C:\ProgramData\CertDrawer\rds-sync.log"

.EXAMPLE
    .\Sync-CertDrawerCertificate.ps1 -BaseUrl "https://certs.example.internal" -Domain "mail.example.com" `
        -TokenFile "C:\ProgramData\CertDrawer\token.xml" `
        -ExchangeSmtp `
        -ExchangeReceiveConnectors "MAIL01\Default Frontend MAIL01","MAIL01\Client Frontend MAIL01" `
        -ExchangeSendConnectors "Outbound to Internet" `
        -LogPath "C:\ProgramData\CertDrawer\exchange-smtp-sync.log"

.EXAMPLE
    .\Sync-CertDrawerCertificate.ps1 -BaseUrl "https://certs.example.internal" -Domain "*.example.com" `
        -TokenEnvVar "CERTDRAWER_TOKEN" -IIS -ExchangeSmtp -WhatIf

.NOTES
    Exit codes:
      0 = Success (updated, already up to date, or usage displayed)
      1 = Import, private key ACL, or role binding failure
      2 = Configuration, network, authentication, or validation failure

    PFX Crypto Compatibility:
      Cert Drawer exports PFX bundles using -macalg sha1 -keypbe PBE-SHA1-3DES -certpbe PBE-SHA1-3DES
      (OpenSSL 3 default provider, avoiding deprecated 40-bit RC2), compatible with Windows Server 2012 R2 through 2025.
#>

[CmdletBinding(SupportsShouldProcess = $true, ConfirmImpact = 'Medium', DefaultParameterSetName = 'SecureString')]
param(
    [ValidateNotNullOrEmpty()]
    [string]$BaseUrl,

    [ValidateNotNullOrEmpty()]
    [string]$Domain,

    [Parameter(ParameterSetName = 'SecureString')]
    [ValidateNotNull()]
    [System.Security.SecureString]$Token,

    [Parameter(ParameterSetName = 'TokenFile')]
    [ValidateNotNullOrEmpty()]
    [string]$TokenFile,

    [Parameter(ParameterSetName = 'TokenEnvVar')]
    [ValidateNotNullOrEmpty()]
    [string]$TokenEnvVar,

    [switch]$IIS,

    [switch]$RDS,

    [ValidateSet('RDGateway', 'RDPublishing', 'RDRedirector', 'RDWebAccess')]
    [string[]]$RdsRoles = @('RDGateway', 'RDPublishing', 'RDRedirector'),

    [string]$RdsConnectionBroker,

    [switch]$ExchangeSmtp,

    [string[]]$ExchangeReceiveConnectors,

    [string[]]$ExchangeSendConnectors,

    [switch]$Exportable,

    [string[]]$KeyReadAccounts = @(),

    [switch]$Force,

    [string]$LogPath,

    [Alias('h')]
    [switch]$Help
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

# Ensure TLS 1.2+ on Windows PowerShell 5.1 (Server 2012 R2 / 2016)
try {
    $currentProto = [System.Net.ServicePointManager]::SecurityProtocol
    [System.Net.ServicePointManager]::SecurityProtocol = $currentProto -bor [System.Net.SecurityProtocolType]::Tls12
} catch {
    # Ignore if runtime forbids modifying SecurityProtocol
}

#region Logging & Utility Helpers

function Write-SyncLog {
    param(
        [Parameter(Mandatory = $true)]
        [ValidateSet('INFO', 'WARN', 'ERROR', 'DEBUG')]
        [string]$Level,

        [Parameter(Mandatory = $true)]
        [string]$Message
    )

    $timestamp = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
    $line = "[$timestamp] [$Level] $Message"

    switch ($Level) {
        'ERROR' { Write-Host $line -ForegroundColor Red }
        'WARN'  { Write-Host $line -ForegroundColor Yellow }
        'DEBUG' { Write-Verbose $line }
        default { Write-Host $line }
    }

    if (-not [string]::IsNullOrWhiteSpace($script:LogPath)) {
        try {
            $logDir = Split-Path -Path $script:LogPath -Parent
            if ($logDir -and -not (Test-Path -LiteralPath $logDir)) {
                New-Item -ItemType Directory -Path $logDir -Force | Out-Null
            }
            Add-Content -LiteralPath $script:LogPath -Value $line -Encoding UTF8
        } catch {
            Write-Host "[$timestamp] [WARN] Failed to write log file '$($script:LogPath)': $($_.Exception.Message)" -ForegroundColor Yellow
        }
    }
}

function ConvertFrom-SecureStringToPlainText {
    param([Parameter(Mandatory = $true)][System.Security.SecureString]$SecureValue)
    $bstr = [IntPtr]::Zero
    try {
        $bstr = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($SecureValue)
        return [System.Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
    } finally {
        if ($bstr -ne [IntPtr]::Zero) {
            [System.Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
        }
    }
}

function ConvertTo-UrlDomainSegment {
    param([Parameter(Mandatory = $true)][string]$RawDomain)
    $trimmed = $RawDomain.Trim().ToLowerInvariant()
    if ($trimmed.StartsWith('*.')) {
        return 'wildcard.' + $trimmed.Substring(2)
    }
    return $trimmed
}

function Normalize-Thumbprint {
    param([string]$Thumbprint)
    if ([string]::IsNullOrWhiteSpace($Thumbprint)) { return '' }
    return ($Thumbprint -replace '[:\s]', '').ToUpperInvariant()
}

function Test-DnsNameMatches {
    param(
        [Parameter(Mandatory = $true)][string]$Pattern,
        [Parameter(Mandatory = $true)][string]$Hostname
    )

    $p = $Pattern.Trim().ToLowerInvariant().TrimEnd('.')
    $h = $Hostname.Trim().ToLowerInvariant().TrimEnd('.')

    if ($p -eq $h) { return $true }

    if ($p.StartsWith('*.')) {
        $suffix = $p.Substring(2)
        if ($h.EndsWith('.' + $suffix)) {
            # Single-label wildcard match per RFC 6125
            $leftPart = $h.Substring(0, $h.Length - $suffix.Length - 1)
            if ($leftPart.Length -gt 0 -and -not $leftPart.Contains('.')) {
                return $true
            }
        }
    }

    return $false
}

function Test-SansCoverDomain {
    param(
        [Parameter(Mandatory = $true)][string[]]$Sans,
        [Parameter(Mandatory = $true)][string]$ExpectedDomain
    )

    foreach ($san in $Sans) {
        if ([string]::IsNullOrWhiteSpace($san)) { continue }
        if (Test-DnsNameMatches -Pattern $san -Hostname $ExpectedDomain) {
            return $true
        }
    }
    return $false
}

function Get-Sha256Hex {
    param([Parameter(Mandatory = $true)][byte[]]$Bytes)
    $sha = [System.Security.Cryptography.SHA256]::Create()
    try {
        $hashBytes = $sha.ComputeHash($Bytes)
        return ([System.BitConverter]::ToString($hashBytes) -replace '-', '').ToLowerInvariant()
    } finally {
        $sha.Dispose()
    }
}

function Read-AuthToken {
    switch ($PSCmdlet.ParameterSetName) {
        'SecureString' {
            return $Token
        }
        'TokenFile' {
            if (-not (Test-Path -LiteralPath $TokenFile)) {
                throw "Token file not found: $TokenFile"
            }
            $ext = [System.IO.Path]::GetExtension($TokenFile).ToLowerInvariant()
            if ($ext -eq '.xml' -or $ext -eq '.clixml') {
                $imported = Import-Clixml -LiteralPath $TokenFile
                if ($imported -is [System.Security.SecureString]) {
                    return $imported
                }
                if ($imported -is [System.Management.Automation.PSCredential]) {
                    return $imported.Password
                }
                throw "Token XML file did not contain a SecureString or PSCredential."
            }
            $rawContent = (Get-Content -LiteralPath $TokenFile -Raw).Trim()
            if ([string]::IsNullOrWhiteSpace($rawContent)) {
                throw "Token file is empty: $TokenFile"
            }
            try {
                return (ConvertTo-SecureString -String $rawContent -ErrorAction Stop)
            } catch {
                return (ConvertTo-SecureString -String $rawContent -AsPlainText -Force)
            } finally {
                $rawContent = $null
            }
        }
        'TokenEnvVar' {
            $envVal = [Environment]::GetEnvironmentVariable($TokenEnvVar)
            if ([string]::IsNullOrWhiteSpace($envVal)) {
                throw "Environment variable '$TokenEnvVar' is not set or empty."
            }
            try {
                return (ConvertTo-SecureString -String $envVal.Trim() -AsPlainText -Force)
            } finally {
                $envVal = $null
            }
        }
    }
}

function New-RestrictedTempDirectory {
    $root = Join-Path -Path $env:TEMP -ChildPath ("CertDrawer_" + [Guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Path $root -Force | Out-Null

    $acl = New-Object System.Security.AccessControl.DirectorySecurity
    $acl.SetAccessRuleProtection($true, $false) # Disable inheritance, remove inherited rules

    $systemSid = New-Object System.Security.Principal.SecurityIdentifier('S-1-5-18')
    $adminsSid = New-Object System.Security.Principal.SecurityIdentifier('S-1-5-32-544')
    $flags = [System.Security.AccessControl.InheritanceFlags]::ContainerInherit -bor [System.Security.AccessControl.InheritanceFlags]::ObjectInherit
    $prop = [System.Security.AccessControl.PropagationFlags]::None
    $allow = [System.Security.AccessControl.AccessControlType]::Allow

    $acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($systemSid, 'FullControl', $flags, $prop, $allow)))
    $acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($adminsSid, 'FullControl', $flags, $prop, $allow)))

    Set-Acl -LiteralPath $root -AclObject $acl
    return $root
}

function Remove-SecureTempFile {
    param([string]$Path)
    if ([string]::IsNullOrWhiteSpace($Path)) { return }
    if (Test-Path -LiteralPath $Path) {
        try {
            $item = Get-Item -LiteralPath $Path -Force
            if ($item.Length -gt 0) {
                $zero = New-Object byte[] $item.Length
                [System.IO.File]::WriteAllBytes($Path, $zero)
                [Array]::Clear($zero, 0, $zero.Length)
            }
        } catch {
            Write-SyncLog -Level WARN -Message "Could not zero-overwrite temp file '$Path': $($_.Exception.Message)"
        } finally {
            Remove-Item -LiteralPath $Path -Force -ErrorAction SilentlyContinue
        }
    }
}

function Get-PrivateKeyFilePath {
    param([Parameter(Mandatory = $true)][System.Security.Cryptography.X509Certificates.X509Certificate2]$Certificate)

    $candidates = @()

    # Try CNG key path first
    try {
        $rsaCng = [System.Security.Cryptography.X509Certificates.RSACertificateExtensions]::GetRSAPrivateKey($Certificate)
        if ($rsaCng -is [System.Security.Cryptography.RSACng]) {
            $uniqueName = $rsaCng.Key.UniqueName
            if ($uniqueName) {
                $cngPath = Join-Path $env:ProgramData "Microsoft\Crypto\Keys\$uniqueName"
                if (Test-Path -LiteralPath $cngPath) { return $cngPath }
                $candidates += $cngPath
            }
        }
    } catch { }

    try {
        $ecdsaCng = [System.Security.Cryptography.X509Certificates.ECDsaCertificateExtensions]::GetECDsaPrivateKey($Certificate)
        if ($ecdsaCng -is [System.Security.Cryptography.ECDsaCng]) {
            $uniqueName = $ecdsaCng.Key.UniqueName
            if ($uniqueName) {
                $cngPath = Join-Path $env:ProgramData "Microsoft\Crypto\Keys\$uniqueName"
                if (Test-Path -LiteralPath $cngPath) { return $cngPath }
            }
        }
    } catch { }

    # Fallback to legacy CSP (RSA\MachineKeys)
    try {
        if ($Certificate.PrivateKey -and $Certificate.PrivateKey.CspKeyContainerInfo) {
            $uniqueName = $Certificate.PrivateKey.CspKeyContainerInfo.UniqueKeyContainerName
            if ($uniqueName) {
                $cspPath = Join-Path $env:ProgramData "Microsoft\Crypto\RSA\MachineKeys\$uniqueName"
                if (Test-Path -LiteralPath $cspPath) { return $cspPath }
                $candidates += $cspPath
            }
        }
    } catch { }

    return $null
}

function Ensure-PrivateKeyReadAcl {
    param(
        [Parameter(Mandatory = $true)][System.Security.Cryptography.X509Certificates.X509Certificate2]$Certificate,
        [Parameter(Mandatory = $true)][string[]]$Accounts
    )

    if (-not $Accounts -or $Accounts.Count -eq 0) { return $true }

    $keyPath = Get-PrivateKeyFilePath -Certificate $Certificate
    if (-not $keyPath) {
        Write-SyncLog -Level ERROR -Message "Unable to locate private key file on disk for thumbprint $($Certificate.Thumbprint)."
        return $false
    }

    Write-SyncLog -Level INFO -Message "Checking private key ACL on: $keyPath"
    $acl = Get-Acl -LiteralPath $keyPath
    $modified = $false

    foreach ($acct in ($Accounts | Select-Object -Unique)) {
        if ([string]::IsNullOrWhiteSpace($acct)) { continue }

        $ntAccount = New-Object System.Security.Principal.NTAccount($acct)
        $sid = $ntAccount.Translate([System.Security.Principal.SecurityIdentifier])

        $hasRead = $false
        foreach ($rule in $acl.Access) {
            if ($rule.AccessControlType -ne [System.Security.AccessControl.AccessControlType]::Allow) { continue }
            $ruleSid = $null
            try {
                $ruleSid = $rule.IdentityReference.Translate([System.Security.Principal.SecurityIdentifier])
            } catch { continue }

            if ($ruleSid -eq $sid -and (($rule.FileSystemRights -band [System.Security.AccessControl.FileSystemRights]::Read) -eq [System.Security.AccessControl.FileSystemRights]::Read)) {
                $hasRead = $true
                break
            }
        }

        if ($hasRead) {
            Write-SyncLog -Level INFO -Message "Account '$acct' already has Read access to private key."
        } else {
            Write-SyncLog -Level INFO -Message "Granting Read access to private key for '$acct'."
            $accessRule = New-Object System.Security.AccessControl.FileSystemAccessRule($acct, 'Read', 'Allow')
            $acl.AddAccessRule($accessRule)
            $modified = $true
        }
    }

    if ($modified) {
        Set-Acl -LiteralPath $keyPath -AclObject $acl
        Write-SyncLog -Level INFO -Message "Updated private key ACL successfully."
    }

    return $true
}

#endregion

#region Role Inspection & Binding Functions

function Get-IisMatchingBindings {
    param([Parameter(Mandatory = $true)][string]$TargetDomain)
    Import-Module WebAdministration -ErrorAction Stop

    $matched = @()
    $bindings = Get-WebBinding -Protocol 'https' -ErrorAction Stop
    foreach ($b in $bindings) {
        $parts = $b.bindingInformation -split ':'
        $hostHeader = if ($parts.Count -ge 3) { $parts[2].Trim() } else { '' }
        if ([string]::IsNullOrWhiteSpace($hostHeader)) { continue }

        if (Test-DnsNameMatches -Pattern $TargetDomain -Hostname $hostHeader) {
            $matched += $b
        }
    }
    return $matched
}

function Test-IisBindingsMatch {
    param(
        [Parameter(Mandatory = $true)][string]$TargetDomain,
        [Parameter(Mandatory = $true)][string]$TargetThumbprint
    )

    $bindings = Get-IisMatchingBindings -TargetDomain $TargetDomain
    if ($bindings.Count -eq 0) {
        Write-SyncLog -Level WARN -Message "No IIS HTTPS bindings matched domain '$TargetDomain'."
        return $true
    }

    foreach ($b in $bindings) {
        $currentHash = Normalize-Thumbprint $b.certificateHash
        if ($currentHash -ne $TargetThumbprint) {
            return $false
        }
    }
    return $true
}

function Apply-IisBindings {
    param(
        [Parameter(Mandatory = $true)][string]$TargetDomain,
        [Parameter(Mandatory = $true)][string]$TargetThumbprint
    )

    $bindings = Get-IisMatchingBindings -TargetDomain $TargetDomain
    if ($bindings.Count -eq 0) {
        Write-SyncLog -Level WARN -Message "IIS: No HTTPS bindings matched domain '$TargetDomain'. Nothing updated."
        return $true
    }

    $previous = @()
    $failed = $false

    foreach ($b in $bindings) {
        $currentHash = Normalize-Thumbprint $b.certificateHash
        $desc = "$($b.ItemXPath) [$($b.bindingInformation)]"

        if (-not $Force -and $currentHash -eq $TargetThumbprint) {
            Write-SyncLog -Level INFO -Message "IIS: Binding already uses thumbprint $TargetThumbprint -> $desc"
            continue
        }

        if ($PSCmdlet.ShouldProcess($desc, "Bind IIS HTTPS certificate $TargetThumbprint")) {
            try {
                $prevStore = if ($b.certificateStoreName) { $b.certificateStoreName } else { 'My' }
                $b.AddSslCertificate($TargetThumbprint, 'My')
                $previous += [PSCustomObject]@{ Binding = $b; Hash = $currentHash; Store = $prevStore; Desc = $desc }
                Write-SyncLog -Level INFO -Message "IIS: Updated binding $desc from '$currentHash' to '$TargetThumbprint'."
            } catch {
                $failed = $true
                Write-SyncLog -Level ERROR -Message "IIS: Failed updating binding $desc : $($_.Exception.Message)"
                break
            }
        }
    }

    if ($failed -and $previous.Count -gt 0) {
        Write-SyncLog -Level WARN -Message "IIS: Rolling back $($previous.Count) updated binding(s) to preserve working state."
        foreach ($p in $previous) {
            if ($p.Hash) {
                try {
                    $p.Binding.AddSslCertificate($p.Hash, $p.Store)
                    Write-SyncLog -Level INFO -Message "IIS: Rolled back binding $($p.Desc) to '$($p.Hash)'."
                } catch {
                    Write-SyncLog -Level ERROR -Message "IIS: Rollback failed for $($p.Desc): $($_.Exception.Message)"
                }
            }
        }
    }

    return (-not $failed)
}

function Get-RdsBrokerFqdn {
    if (-not [string]::IsNullOrWhiteSpace($RdsConnectionBroker)) {
        return $RdsConnectionBroker
    }
    return ([System.Net.Dns]::GetHostEntry($env:COMPUTERNAME).HostName)
}

function Test-RdsBindingsMatch {
    param([Parameter(Mandatory = $true)][string]$TargetThumbprint)
    Import-Module RemoteDesktop -ErrorAction Stop
    $broker = Get-RdsBrokerFqdn

    foreach ($role in $RdsRoles) {
        $rdCert = Get-RDCertificate -Role $role -ConnectionBroker $broker -ErrorAction Stop
        $current = Normalize-Thumbprint $rdCert.Thumbprint
        if ($current -ne $TargetThumbprint) {
            return $false
        }
    }
    return $true
}

function Apply-RdsBindings {
    param(
        [Parameter(Mandatory = $true)][string]$TargetThumbprint,
        [Parameter(Mandatory = $true)][string]$PfxPath,
        [Parameter(Mandatory = $true)][System.Security.SecureString]$PfxPassword
    )

    Import-Module RemoteDesktop -ErrorAction Stop
    $broker = Get-RdsBrokerFqdn
    $allOk = $true

    foreach ($role in $RdsRoles) {
        try {
            $rdCert = Get-RDCertificate -Role $role -ConnectionBroker $broker -ErrorAction Stop
            $current = Normalize-Thumbprint $rdCert.Thumbprint

            if (-not $Force -and $current -eq $TargetThumbprint) {
                Write-SyncLog -Level INFO -Message "RDS: Role '$role' already uses thumbprint $TargetThumbprint."
                continue
            }

            if ($PSCmdlet.ShouldProcess("RDS Role '$role' on $broker", "Set certificate to $TargetThumbprint")) {
                Set-RDCertificate -Role $role -ImportPath $PfxPath -Password $PfxPassword -ConnectionBroker $broker -Force -ErrorAction Stop
                Write-SyncLog -Level INFO -Message "RDS: Updated role '$role' on $broker to thumbprint $TargetThumbprint (previous: '$current')."
            }
        } catch {
            $allOk = $false
            Write-SyncLog -Level ERROR -Message "RDS: Failed updating role '$role' on $broker : $($_.Exception.Message)"
        }
    }

    return $allOk
}

function Initialize-ExchangeSnapin {
    if (Get-Command Get-ExchangeCertificate -ErrorAction SilentlyContinue) {
        return
    }
    if (Get-PSSnapin -Registered -Name 'Microsoft.Exchange.Management.PowerShell.SnapIn' -ErrorAction SilentlyContinue) {
        Add-PSSnapin 'Microsoft.Exchange.Management.PowerShell.SnapIn' -ErrorAction Stop
        return
    }
    if (Get-PSSnapin -Registered -Name 'Microsoft.Exchange.Management.PowerShell.E2010' -ErrorAction SilentlyContinue) {
        Add-PSSnapin 'Microsoft.Exchange.Management.PowerShell.E2010' -ErrorAction Stop
        return
    }
    throw "Exchange Management Shell cmdlets are not available on this host."
}

function Test-ExchangeSmtpBindingsMatch {
    param(
        [Parameter(Mandatory = $true)][string]$TargetDomain,
        [Parameter(Mandatory = $true)][string]$TargetThumbprint
    )

    Initialize-ExchangeSnapin
    $exCert = Get-ExchangeCertificate -Thumbprint $TargetThumbprint -ErrorAction SilentlyContinue
    if (-not $exCert) { return $false }

    # Check Exchange connector bindings safely under StrictMode
    if (-not ($exCert.PSObject.Properties.Name -contains 'Services')) { return $false }
    if ($exCert.Services -notmatch 'SMTP') { return $false }

    $expectedTlsName = "<I>$($exCert.Issuer)<S>$($exCert.Subject)"

    $recvConnectors = if ($ExchangeReceiveConnectors -and $ExchangeReceiveConnectors.Count -gt 0) {
        foreach ($id in $ExchangeReceiveConnectors) { Get-ReceiveConnector -Identity $id -ErrorAction Stop }
    } else {
        Get-ReceiveConnector -Server $env:COMPUTERNAME -ErrorAction Stop | Where-Object {
            ($_.Fqdn -and (Test-DnsNameMatches -Pattern $TargetDomain -Hostname $_.Fqdn)) -or
            ($_.TlsCertificateName -and $_.TlsCertificateName -eq $expectedTlsName)
        }
    }

    foreach ($rc in @($recvConnectors)) {
        if (-not $rc) { continue }
        if ([string]$rc.TlsCertificateName -ne $expectedTlsName) {
            return $false
        }
    }

    $sendConnectors = if ($ExchangeSendConnectors -and $ExchangeSendConnectors.Count -gt 0) {
        foreach ($id in $ExchangeSendConnectors) { Get-SendConnector -Identity $id -ErrorAction Stop }
    } else {
        Get-SendConnector -ErrorAction Stop | Where-Object {
            ($_.Fqdn -and (Test-DnsNameMatches -Pattern $TargetDomain -Hostname $_.Fqdn)) -or
            ($_.TlsCertificateName -and $_.TlsCertificateName -eq $expectedTlsName)
        }
    }

    foreach ($sc in @($sendConnectors)) {
        if (-not $sc) { continue }
        if ([string]$sc.TlsCertificateName -ne $expectedTlsName) {
            return $false
        }
    }

    return $true
}

function Apply-ExchangeSmtpBindings {
    param(
        [Parameter(Mandatory = $true)][string]$TargetDomain,
        [Parameter(Mandatory = $true)][System.Security.Cryptography.X509Certificates.X509Certificate2]$Certificate
    )

    Initialize-ExchangeSnapin
    $thumbprint = Normalize-Thumbprint $Certificate.Thumbprint
    $tlsCertName = "<I>$($Certificate.Issuer)<S>$($Certificate.Subject)"
    $allOk = $true

    try {
        $exCert = Get-ExchangeCertificate -Thumbprint $thumbprint -ErrorAction Stop
        if ($Force -or ($exCert.Services -notmatch 'SMTP')) {
            if ($PSCmdlet.ShouldProcess("Exchange certificate $thumbprint", "Enable SMTP service")) {
                Enable-ExchangeCertificate -Thumbprint $thumbprint -Services SMTP -Force -ErrorAction Stop
                Write-SyncLog -Level INFO -Message "Exchange: Enabled SMTP service on certificate $thumbprint."
            }
        } else {
            Write-SyncLog -Level INFO -Message "Exchange: SMTP service already enabled on certificate $thumbprint."
        }
    } catch {
        Write-SyncLog -Level ERROR -Message "Exchange: Failed to enable SMTP service on $thumbprint : $($_.Exception.Message)"
        return $false
    }

    $recvConnectors = if ($ExchangeReceiveConnectors -and $ExchangeReceiveConnectors.Count -gt 0) {
        foreach ($id in $ExchangeReceiveConnectors) { Get-ReceiveConnector -Identity $id -ErrorAction Stop }
    } else {
        $matchCn = ($TargetDomain -replace '^\*\.', '')
        Get-ReceiveConnector -Server $env:COMPUTERNAME -ErrorAction Stop | Where-Object {
            ($_.Fqdn -and (Test-DnsNameMatches -Pattern $TargetDomain -Hostname $_.Fqdn)) -or
            ($_.TlsCertificateName -and $_.TlsCertificateName -like "*CN=$matchCn*")
        }
    }

    foreach ($rc in @($recvConnectors)) {
        if (-not $rc) { continue }
        $prevName = [string]$rc.TlsCertificateName
        if (-not $Force -and $prevName -eq $tlsCertName) {
            Write-SyncLog -Level INFO -Message "Exchange: ReceiveConnector '$($rc.Identity)' already uses target TlsCertificateName."
            continue
        }
        if ($PSCmdlet.ShouldProcess("ReceiveConnector '$($rc.Identity)'", "Set TlsCertificateName to '$tlsCertName'")) {
            try {
                Set-ReceiveConnector -Identity $rc.Identity -TlsCertificateName $tlsCertName -ErrorAction Stop
                Write-SyncLog -Level INFO -Message "Exchange: Updated ReceiveConnector '$($rc.Identity)' (previous: '$prevName')."
            } catch {
                $allOk = $false
                Write-SyncLog -Level ERROR -Message "Exchange: Failed updating ReceiveConnector '$($rc.Identity)': $($_.Exception.Message)"
            }
        }
    }

    $sendConnectors = if ($ExchangeSendConnectors -and $ExchangeSendConnectors.Count -gt 0) {
        foreach ($id in $ExchangeSendConnectors) { Get-SendConnector -Identity $id -ErrorAction Stop }
    } else {
        $matchCn = ($TargetDomain -replace '^\*\.', '')
        Get-SendConnector -ErrorAction Stop | Where-Object {
            ($_.Fqdn -and (Test-DnsNameMatches -Pattern $TargetDomain -Hostname $_.Fqdn)) -or
            ($_.TlsCertificateName -and $_.TlsCertificateName -like "*CN=$matchCn*")
        }
    }

    foreach ($sc in @($sendConnectors)) {
        if (-not $sc) { continue }
        $prevName = [string]$sc.TlsCertificateName
        if (-not $Force -and $prevName -eq $tlsCertName) {
            Write-SyncLog -Level INFO -Message "Exchange: SendConnector '$($sc.Identity)' already uses target TlsCertificateName."
            continue
        }
        if ($PSCmdlet.ShouldProcess("SendConnector '$($sc.Identity)'", "Set TlsCertificateName to '$tlsCertName'")) {
            try {
                Set-SendConnector -Identity $sc.Identity -TlsCertificateName $tlsCertName -ErrorAction Stop
                Write-SyncLog -Level INFO -Message "Exchange: Updated SendConnector '$($sc.Identity)' (previous: '$prevName')."
            } catch {
                $allOk = $false
                Write-SyncLog -Level ERROR -Message "Exchange: Failed updating SendConnector '$($sc.Identity)': $($_.Exception.Message)"
            }
        }
    }

    return $allOk
}

#endregion

function Show-Usage {
    Write-Host @'
Sync-CertDrawerCertificate.ps1 - Sync a TLS certificate from Cert Drawer to Windows Server

USAGE:
  .\Sync-CertDrawerCertificate.ps1 -BaseUrl <https://...> -Domain <fqdn|*.domain>
      (-Token <SecureString> | -TokenFile <path> | -TokenEnvVar <name>)
      [-IIS] [-RDS [-RdsRoles <roles>] [-RdsConnectionBroker <fqdn>]]
      [-ExchangeSmtp [-ExchangeReceiveConnectors <ids>] [-ExchangeSendConnectors <ids>]]
      [-Exportable] [-KeyReadAccounts <accounts>] [-Force] [-LogPath <path>] [-WhatIf]

REQUIRED PARAMETERS:
  -BaseUrl      HTTPS URL of Cert Drawer (e.g. https://certs.example.internal)
  -Domain       Exact domain name in Cert Drawer (e.g. mail.example.com or *.example.com)
                Wildcards (*.example.com) are mapped to wildcard.example.com in the API URL.
  -Token        Scoped API bearer token as a SecureString
  -TokenFile    Path to DPAPI XML SecureString file (recommended) or ACL-restricted text file
  -TokenEnvVar  Name of environment variable containing the API bearer token

ROLE SWITCHES (optional; omit all to only import into Cert:\LocalMachine\My):
  -IIS                        Update matching IIS HTTPS bindings
  -RDS                        Update RDS roles via Set-RDCertificate (default: RDGateway, RDPublishing, RDRedirector)
    -RdsRoles                 Subset of: RDGateway, RDPublishing, RDRedirector, RDWebAccess
    -RdsConnectionBroker      Connection Broker FQDN (default: local host FQDN)
  -ExchangeSmtp               Enable SMTP service and update TlsCertificateName on Exchange connectors
    -ExchangeReceiveConnectors  Specific Receive Connector identities (default: auto-match FQDN/CN)
    -ExchangeSendConnectors     Specific Send Connector identities (default: auto-match FQDN/CN)

OTHER OPTIONS:
  -Exportable       Mark imported private key as exportable (default: off)
  -KeyReadAccounts  Extra accounts granted private key Read ACL (IIS_IUSRS / NETWORK SERVICE added per role)
  -Force            Force download, re-import, and role rebinding even when thumbprints match
  -LogPath          Append timestamped logs to a file
  -WhatIf           Dry-run: validate bundle and print planned actions without changing the system
  -Help             Show this usage message

CREATE A DPAPI TOKEN FILE (run as the scheduled task account, e.g. for Ivanti):
  Read-Host -AsSecureString "API Token" | Export-Clixml "C:\ProgramData\CertDrawer\token.xml"

EXAMPLES:
  1. IIS HTTPS bindings (dry-run):
     .\Sync-CertDrawerCertificate.ps1 `
       -BaseUrl "https://certs.example.internal" `
       -Domain "web.example.com" `
       -TokenFile "C:\ProgramData\CertDrawer\token.xml" `
       -IIS -WhatIf

  2. Remote Desktop Services (explicit roles + Connection Broker):
     .\Sync-CertDrawerCertificate.ps1 `
       -BaseUrl "https://certs.example.internal" `
       -Domain "rds.example.com" `
       -TokenFile "C:\ProgramData\CertDrawer\token.xml" `
       -RDS -RdsRoles RDGateway,RDPublishing,RDRedirector,RDWebAccess `
       -RdsConnectionBroker "rdcb01.example.internal" `
       -LogPath "C:\ProgramData\CertDrawer\rds-sync.log"

  3. Exchange SMTP Receive & Send Connectors (explicit connector identities):
     .\Sync-CertDrawerCertificate.ps1 `
       -BaseUrl "https://certs.example.internal" `
       -Domain "mail.example.com" `
       -TokenFile "C:\ProgramData\CertDrawer\token.xml" `
       -ExchangeSmtp `
       -ExchangeReceiveConnectors "MAIL01\Default Frontend MAIL01","MAIL01\Client Frontend MAIL01" `
       -ExchangeSendConnectors "Outbound to Internet" `
       -LogPath "C:\ProgramData\CertDrawer\exchange-smtp-sync.log"

  4. Exchange SMTP auto-discovery with a wildcard certificate:
     .\Sync-CertDrawerCertificate.ps1 `
       -BaseUrl "https://certs.example.internal" `
       -Domain "*.example.com" `
       -TokenEnvVar "CERTDRAWER_TOKEN" `
       -ExchangeSmtp -WhatIf

EXIT CODES:
  0 = Success (updated, already up to date, or usage displayed)
  1 = Import, private key ACL, or role binding failure
  2 = Configuration, network, authentication, or validation failure

For full parameter details run:
  Get-Help .\Sync-CertDrawerCertificate.ps1 -Full
'@
}

#region Main Execution

if ($Help -or $PSBoundParameters.Count -eq 0) {
    Show-Usage
    exit 0
}

$missingParams = @()
if ([string]::IsNullOrWhiteSpace($BaseUrl)) { $missingParams += '-BaseUrl' }
if ([string]::IsNullOrWhiteSpace($Domain))  { $missingParams += '-Domain' }
if ($null -eq $Token -and [string]::IsNullOrWhiteSpace($TokenFile) -and [string]::IsNullOrWhiteSpace($TokenEnvVar)) {
    $missingParams += '(-Token | -TokenFile | -TokenEnvVar)'
}
if ($missingParams.Count -gt 0) {
    Write-SyncLog -Level ERROR -Message "Missing required parameter(s): $($missingParams -join ', ')"
    Write-Host "Run .\Sync-CertDrawerCertificate.ps1 with no arguments (or -Help) to view usage and examples." -ForegroundColor Yellow
    exit 2
}

$exitCode = 0
$tokenSecure = $null
$tokenPlain = $null
$pfxBytes = $null
$pfxPasswordSecure = $null
$pfxPasswordPlain = $null
$tempDir = $null
$tempPfxPath = $null
$importedCert = $null

try {
    # Validate BaseUrl requires HTTPS
    $parsedUri = $null
    if (-not [Uri]::TryCreate($BaseUrl.TrimEnd('/'), [UriKind]::Absolute, [ref]$parsedUri) -or $parsedUri.Scheme -ne 'https') {
        Write-SyncLog -Level ERROR -Message "BaseUrl must be a valid https:// URL. Received: $BaseUrl"
        exit 2
    }

    $normalizedBaseUrl = $BaseUrl.TrimEnd('/')
    $urlDomainSegment = ConvertTo-UrlDomainSegment -RawDomain $Domain
    $encodedDomain = [Uri]::EscapeDataString($urlDomainSegment)

    $metadataUrl = "$normalizedBaseUrl/api/v1/certs/$encodedDomain/metadata"
    $bundleUrl = "$normalizedBaseUrl/api/v1/certs/$encodedDomain/bundle?format=pfx"

    $tokenSecure = Read-AuthToken
    $tokenPlain = ConvertFrom-SecureStringToPlainText -SecureValue $tokenSecure

    $headers = @{
        'Authorization' = "Bearer $tokenPlain"
        'Accept'        = 'application/json'
    }

    Write-SyncLog -Level INFO -Message "Checking metadata for '$Domain' at $metadataUrl"
    $metadata = Invoke-RestMethod -Method Get -Uri $metadataUrl -Headers $headers -ErrorAction Stop

    if (-not ($metadata.PSObject.Properties.Name -contains 'thumbprint') -or [string]::IsNullOrWhiteSpace([string]$metadata.thumbprint)) {
        Write-SyncLog -Level ERROR -Message "Metadata response missing 'thumbprint'."
        exit 2
    }

    $targetThumbprint = Normalize-Thumbprint $metadata.thumbprint
    Write-SyncLog -Level INFO -Message "Remote certificate thumbprint: $targetThumbprint (expires: $($metadata.not_after))"

    # Check local certificate store and enabled role bindings
    $existingCert = Get-ChildItem -Path 'Cert:\LocalMachine\My' -ErrorAction Stop |
        Where-Object { (Normalize-Thumbprint $_.Thumbprint) -eq $targetThumbprint -and $_.HasPrivateKey } |
        Select-Object -First 1

    $needsImport = ($Force -or ($null -eq $existingCert))
    $rolesNeedUpdate = $false

    if (-not $needsImport) {
        if ($IIS -and -not (Test-IisBindingsMatch -TargetDomain $Domain -TargetThumbprint $targetThumbprint)) {
            Write-SyncLog -Level INFO -Message "IIS binding drift detected; will repair bindings."
            $rolesNeedUpdate = $true
        }
        if ($RDS -and -not (Test-RdsBindingsMatch -TargetThumbprint $targetThumbprint)) {
            Write-SyncLog -Level INFO -Message "RDS binding drift detected; will download bundle (Set-RDCertificate requires PFX)."
            $rolesNeedUpdate = $true
            $needsImport = $true
        }
        if ($ExchangeSmtp -and -not (Test-ExchangeSmtpBindingsMatch -TargetDomain $Domain -TargetThumbprint $targetThumbprint)) {
            Write-SyncLog -Level INFO -Message "Exchange SMTP binding drift detected; will repair bindings."
            $rolesNeedUpdate = $true
        }
    }

    if (-not $needsImport -and -not $rolesNeedUpdate -and -not $Force) {
        Write-SyncLog -Level INFO -Message "Certificate $targetThumbprint for '$Domain' is already installed and bound. Nothing to do."
        exit 0
    }

    # Build required private key read accounts
    $requiredAccounts = @($KeyReadAccounts)
    if ($IIS) { $requiredAccounts += 'IIS_IUSRS' }
    if ($RDS -or $ExchangeSmtp) { $requiredAccounts += 'NT AUTHORITY\NETWORK SERVICE' }
    $requiredAccounts = @($requiredAccounts | Where-Object { -not [string]::IsNullOrWhiteSpace($_) } | Select-Object -Unique)

    if ($needsImport) {
        Write-SyncLog -Level INFO -Message "Downloading PFX bundle from $bundleUrl"
        $bundleHeaders = $headers.Clone()
        $bundleHeaders['Cache-Control'] = 'no-cache'
        $bundle = Invoke-RestMethod -Method Get -Uri $bundleUrl -Headers $bundleHeaders -ErrorAction Stop

        foreach ($field in @('domain', 'thumbprint', 'not_before', 'not_after', 'sans', 'pfx_base64', 'pfx_password', 'sha256_pfx')) {
            if (-not ($bundle.PSObject.Properties.Name -contains $field) -or $null -eq $bundle.$field -or ($bundle.$field -is [string] -and [string]::IsNullOrWhiteSpace($bundle.$field))) {
                Write-SyncLog -Level ERROR -Message "Bundle response missing required field '$field'."
                exit 2
            }
        }

        $bundleThumbprint = Normalize-Thumbprint $bundle.thumbprint
        if ($bundleThumbprint -ne $targetThumbprint) {
            Write-SyncLog -Level ERROR -Message "Thumbprint mismatch between metadata ($targetThumbprint) and bundle ($bundleThumbprint)."
            exit 2
        }

        # Decode and verify SHA-256 digest of raw PFX bytes
        $pfxBytes = [Convert]::FromBase64String($bundle.pfx_base64)
        $actualSha256 = Get-Sha256Hex -Bytes $pfxBytes
        $expectedSha256 = $bundle.sha256_pfx.Trim().ToLowerInvariant()
        if ($actualSha256 -ne $expectedSha256) {
            Write-SyncLog -Level ERROR -Message "PFX SHA-256 verification failed! Expected '$expectedSha256', got '$actualSha256'."
            exit 2
        }
        Write-SyncLog -Level INFO -Message "Verified PFX SHA-256 digest: $actualSha256"

        # Verify validity window (UTC)
        $nowUtc = [DateTimeOffset]::UtcNow
        $notBefore = [DateTimeOffset]::Parse($bundle.not_before, [System.Globalization.CultureInfo]::InvariantCulture).ToUniversalTime()
        $notAfter = [DateTimeOffset]::Parse($bundle.not_after, [System.Globalization.CultureInfo]::InvariantCulture).ToUniversalTime()

        if ($nowUtc -lt $notBefore -or $nowUtc -gt $notAfter) {
            Write-SyncLog -Level ERROR -Message "Certificate validity check failed: now=$($nowUtc.ToString('o')), not_before=$($notBefore.ToString('o')), not_after=$($notAfter.ToString('o'))."
            exit 2
        }
        Write-SyncLog -Level INFO -Message "Verified validity window: $($notBefore.ToString('u')) -> $($notAfter.ToString('u'))"

        # Verify SAN coverage
        $sansArray = @($bundle.sans)
        if (-not (Test-SansCoverDomain -Sans $sansArray -ExpectedDomain $Domain)) {
            Write-SyncLog -Level ERROR -Message "Certificate SANs [$($sansArray -join ', ')] do not cover expected domain '$Domain'."
            exit 2
        }
        Write-SyncLog -Level INFO -Message "Verified SAN coverage for '$Domain'."

        $pfxPasswordPlain = [string]$bundle.pfx_password
        $pfxPasswordSecure = ConvertTo-SecureString -String $pfxPasswordPlain -AsPlainText -Force

        if ($WhatIfPreference) {
            Write-SyncLog -Level INFO -Message "[WhatIf] Would import PFX ($($pfxBytes.Length) bytes, thumbprint $bundleThumbprint, exportable=$Exportable) into Cert:\LocalMachine\My."
            if ($requiredAccounts.Count -gt 0) {
                Write-SyncLog -Level INFO -Message "[WhatIf] Would verify private key Read ACLs for: $($requiredAccounts -join ', ')"
            }
            if ($IIS) { Write-SyncLog -Level INFO -Message "[WhatIf] Would apply IIS HTTPS bindings for '$Domain'." }
            if ($RDS) { Write-SyncLog -Level INFO -Message "[WhatIf] Would apply RDS roles: $($RdsRoles -join ', ')." }
            if ($ExchangeSmtp) { Write-SyncLog -Level INFO -Message "[WhatIf] Would enable Exchange SMTP and update matching Receive/Send connectors." }
            exit 0
        }

        # Write temporary PFX inside ACL-restricted directory
        $tempDir = New-RestrictedTempDirectory
        $tempPfxPath = Join-Path -Path $tempDir -ChildPath ("cert_" + [Guid]::NewGuid().ToString('N') + '.pfx')
        [System.IO.File]::WriteAllBytes($tempPfxPath, $pfxBytes)

        # Import into LocalMachine\My
        $importParams = @{
            FilePath          = $tempPfxPath
            CertStoreLocation = 'Cert:\LocalMachine\My'
            Password          = $pfxPasswordSecure
            ErrorAction       = 'Stop'
        }
        if ($Exportable) {
            $importParams['Exportable'] = $true
        }

        Write-SyncLog -Level INFO -Message "Importing certificate $bundleThumbprint into Cert:\LocalMachine\My (exportable=$Exportable)."
        $importedCert = Import-PfxCertificate @importParams | Where-Object { (Normalize-Thumbprint $_.Thumbprint) -eq $bundleThumbprint } | Select-Object -First 1

        if (-not $importedCert) {
            $importedCert = Get-Item -LiteralPath "Cert:\LocalMachine\My\$bundleThumbprint" -ErrorAction SilentlyContinue
        }
        if (-not $importedCert -or -not $importedCert.HasPrivateKey) {
            Write-SyncLog -Level ERROR -Message "Imported certificate $bundleThumbprint is missing or has no private key."
            exit 1
        }
        Write-SyncLog -Level INFO -Message "Imported certificate successfully: $($importedCert.Subject) [$($importedCert.Thumbprint)]"
    } else {
        $importedCert = $existingCert
    }

    # Verify private key read permissions
    if (-not $WhatIfPreference -and $requiredAccounts.Count -gt 0) {
        if (-not (Ensure-PrivateKeyReadAcl -Certificate $importedCert -Accounts $requiredAccounts)) {
            $exitCode = 1
        }
    }

    # Apply enabled role bindings independently so working bindings remain intact on partial failure
    if ($IIS) {
        Write-SyncLog -Level INFO -Message "Applying IIS role bindings..."
        if (-not (Apply-IisBindings -TargetDomain $Domain -TargetThumbprint $targetThumbprint)) {
            $exitCode = 1
        }
    }

    if ($RDS) {
        Write-SyncLog -Level INFO -Message "Applying RDS role bindings..."
        if (-not $tempPfxPath) {
            Write-SyncLog -Level ERROR -Message "RDS update requires a PFX file path, which was not downloaded."
            $exitCode = 1
        } elseif (-not (Apply-RdsBindings -TargetThumbprint $targetThumbprint -PfxPath $tempPfxPath -PfxPassword $pfxPasswordSecure)) {
            $exitCode = 1
        }
    }

    if ($ExchangeSmtp) {
        Write-SyncLog -Level INFO -Message "Applying Exchange SMTP role bindings..."
        if (-not (Apply-ExchangeSmtpBindings -TargetDomain $Domain -Certificate $importedCert)) {
            $exitCode = 1
        }
    }

    if ($exitCode -eq 0) {
        Write-SyncLog -Level INFO -Message "Certificate sync completed successfully for '$Domain' ($targetThumbprint)."
    } else {
        Write-SyncLog -Level ERROR -Message "Certificate sync completed with errors for '$Domain' (exit code $exitCode)."
    }
} catch {
    Write-SyncLog -Level ERROR -Message "Fatal error: $($_.Exception.Message)"
    if ($exitCode -eq 0) {
        $exitCode = 2
    }
} finally {
    # Shred temporary PFX file and directory
    if ($tempPfxPath) { Remove-SecureTempFile -Path $tempPfxPath }
    if ($tempDir -and (Test-Path -LiteralPath $tempDir)) {
        Remove-Item -LiteralPath $tempDir -Recurse -Force -ErrorAction SilentlyContinue
    }

    # Zero sensitive in-memory buffers
    if ($pfxBytes -is [byte[]] -and $pfxBytes.Length -gt 0) {
        [Array]::Clear($pfxBytes, 0, $pfxBytes.Length)
    }
    $pfxBytes = $null
    $tokenPlain = $null
    $pfxPasswordPlain = $null

    if ($tokenSecure -is [System.Security.SecureString]) { $tokenSecure.Dispose() }
    if ($pfxPasswordSecure -is [System.Security.SecureString]) { $pfxPasswordSecure.Dispose() }
    if ($importedCert -is [System.IDisposable]) { $importedCert.Dispose() }

    [System.GC]::Collect()
}

exit $exitCode

#endregion
