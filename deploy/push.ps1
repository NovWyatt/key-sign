<#
.SYNOPSIS
Đẩy commit đang checkout lên máy chủ và cài bằng key-sign-deploy; hoặc dựng máy chủ lần đầu (-Setup).

.EXAMPLE
.\deploy\push.ps1 -Server root@203.0.113.10 -Setup -Domain duyet.congty.vn -Email it@congty.vn
Dựng máy chủ Ubuntu mới (đăng nhập root hoặc user có sudo), HTTPS bằng Let's Encrypt.

.EXAMPLE
.\deploy\push.ps1 -Server admin@192.168.1.20 -Setup -Domain 192.168.1.20 -Tls selfsigned
Máy chủ nội bộ không có tên miền: chứng chỉ tự ký.

.EXAMPLE
.\deploy\push.ps1 -Server keysign@duyet.congty.vn
Triển khai commit HEAD (chỉ code đã commit mới được gửi đi).
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Server,
    [int]$Port = 22,
    [switch]$Setup,
    [string]$Domain,
    [string]$Email,
    [ValidateSet('letsencrypt', 'selfsigned')][string]$Tls = 'letsencrypt',
    [switch]$AllowDirty
)

$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot

function Invoke-Checked([string]$File, [string[]]$Arguments) {
    & $File @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$File thất bại (mã thoát $LASTEXITCODE)" }
}

# Máy chủ in tiếng Việt UTF-8; đặt console về UTF-8 để không bị lỗi font
$previousEncoding = [Console]::OutputEncoding
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$archive = $null

try {
    if ($Setup) {
        if ($Domain -notmatch '^[A-Za-z0-9.-]+$') { throw 'Cần -Domain là tên miền hoặc địa chỉ IP của máy chủ' }
        if ($Email -and $Email -notmatch '^[^\s''"]+@[^\s''"]+$') { throw 'Email không hợp lệ' }

        $options = "--domain $Domain --tls $Tls"
        if ($Email) { $options += " --email '$Email'" }

        # Chép thư mục deploy/server vào ~/key-sign-setup trên máy chủ rồi chạy bằng sudo
        Invoke-Checked ssh @('-p', $Port, $Server, 'rm -rf ~/key-sign-setup')
        Invoke-Checked scp @('-P', $Port, '-r', (Join-Path $repo 'deploy\server'), "${Server}:key-sign-setup")
        Invoke-Checked ssh @('-t', '-p', $Port, $Server, "sudo bash ~/key-sign-setup/setup-server.sh $options")
        return
    }

    $dirty = git -C $repo status --porcelain
    if ($LASTEXITCODE -ne 0) { throw 'Không đọc được trạng thái git' }
    if ($dirty -and -not $AllowDirty) {
        throw 'Còn thay đổi chưa commit. Commit trước, hoặc thêm -AllowDirty (vẫn chỉ gửi commit HEAD).'
    }

    $revision = (git -C $repo rev-parse --short=12 HEAD).Trim()
    $name = "key-sign-$revision.tar.gz"
    $buildDir = Join-Path $repo 'deploy\.build'
    New-Item -ItemType Directory -Force $buildDir | Out-Null
    $archive = Join-Path $buildDir $name

    Write-Host "Đóng gói commit $revision"
    Invoke-Checked git @('-C', $repo, 'archive', '--format=tar.gz', '-o', $archive, 'HEAD')

    Write-Host "Gửi lên $Server"
    Invoke-Checked scp @('-P', $Port, $archive, "${Server}:$name")
    Invoke-Checked ssh @('-p', $Port, $Server, "key-sign-deploy ~/$name $revision; code=`$?; rm -f ~/$name; exit `$code")
}
finally {
    if ($archive -and (Test-Path $archive)) { Remove-Item $archive }
    [Console]::OutputEncoding = $previousEncoding
}
