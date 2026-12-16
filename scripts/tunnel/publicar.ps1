# =====================================================================
#  Obralia · publicar desde este PC con Cloudflare Tunnel
#
#    powershell -ExecutionPolicy Bypass -File scripts\tunnel\publicar.ps1
#
#  Úsalo cada vez que enciendas el PC. Levanta la app, pide un túnel NUEVO
#  (el anterior muere al apagar o suspender), guarda la URL en TUNNEL_URL
#  del .env (enlaces de los correos), reinicia la app y muestra la URL.
#
#  Para dejar de publicar (vuelve al uso normal en http://localhost:8088):
#    powershell -ExecutionPolicy Bypass -File scripts\tunnel\publicar.ps1 -Detener
# =====================================================================

param([switch]$Detener)

$ErrorActionPreference = "Stop"
Set-Location (Join-Path $PSScriptRoot "..\..")

$envFile = ".env"
$compose = @("compose", "-f", "docker-compose.yml", "-f", "docker-compose.tunnel.yml")

if (-not (Test-Path $envFile)) { throw "No existe $envFile (copie .env.example)" }

function Set-EnvValue([string]$name, [string]$value) {
    # Sin BOM y conservando los saltos de línea del archivo
    $path = (Resolve-Path $envFile).Path
    $text = [IO.File]::ReadAllText($path)
    if ($text -match "(?m)^$name=") { $text = [regex]::Replace($text, "(?m)^$name=.*$", "$name=$value") }
    else { if (-not $text.EndsWith("`n")) { $text += "`n" }; $text += "$name=$value`n" }
    [IO.File]::WriteAllText($path, $text, (New-Object Text.UTF8Encoding($false)))
}

if ($Detener) {
    Write-Host "Cerrando el túnel y volviendo al uso normal..."
    & docker @compose rm -sf tunnel
    Set-EnvValue "TUNNEL_URL" ""
    & docker compose up -d
    if ($LASTEXITCODE -ne 0) { throw "docker compose up falló" }
    Write-Host "Obralia ya no está publicada. Local: http://localhost:8088" -ForegroundColor Green
    exit 0
}

Write-Host "[1/4] Levantando Obralia..."
& docker @compose up -d
if ($LASTEXITCODE -ne 0) { throw "docker compose up falló" }

Write-Host "[2/4] Pidiendo un túnel nuevo a Cloudflare..."
& docker @compose up -d --force-recreate tunnel
if ($LASTEXITCODE -ne 0) { throw "no se pudo recrear el túnel" }

$url = $null
for ($i = 0; $i -lt 30 -and -not $url; $i++) {
    Start-Sleep -Seconds 2
    # cloudflared escribe en stderr; vía cmd para que PowerShell 5.1 no lo trate como error
    $logs = (cmd /c "docker logs obralia-tunnel 2>&1") | Out-String
    $m = [regex]::Matches($logs, "https://[a-z0-9-]+\.trycloudflare\.com")
    if ($m.Count -gt 0) { $url = $m[$m.Count - 1].Value }
}
if (-not $url) { throw "Cloudflare no entregó una URL; revisa: docker logs obralia-tunnel" }

Write-Host "[3/4] Guardando la URL en $envFile y reiniciando la app..."
Set-EnvValue "TUNNEL_URL" $url
& docker @compose up -d api queue scheduler
if ($LASTEXITCODE -ne 0) { throw "no se pudo reiniciar la app" }

Write-Host "[4/4] Esperando a que la URL responda..."
$ok = $false
for ($i = 0; $i -lt 20 -and -not $ok; $i++) {
    Start-Sleep -Seconds 3
    try { $ok = (Invoke-WebRequest -Uri "$url/ingresar" -UseBasicParsing -TimeoutSec 10).StatusCode -eq 200 } catch { }
}

Write-Host ""
if ($ok) { Write-Host "Obralia publicada en: $url" -ForegroundColor Green }
else { Write-Host "URL asignada: $url (aún no responde; espera un minuto e inténtalo)" -ForegroundColor Yellow }
