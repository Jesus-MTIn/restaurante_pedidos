<#
.SYNOPSIS
  Verificación end-to-end de la Práctica 3.4 - Arquitectura reactiva y de eventos.

.DESCRIPTION
  Crea dos solicitudes válidas, consulta ambas, verifica en el log que cada una
  tenga exactamente una reacción de auditoría y una de notificación con el mismo
  correlation_id, ejecuta una solicitud inválida y confirma que no genera eventos.

  Requiere la API en ejecución y credenciales válidas.

.PARAMETER BaseUrl
  URL base de la API (por defecto http://127.0.0.1:8000).

.PARAMETER AuthUser
  Usuario para Basic Auth. Si se omite, usa la variable de entorno API_AUTH_USER.

.PARAMETER AuthPassword
  Contraseña para Basic Auth. Si se omite, usa la variable de entorno API_AUTH_PASSWORD.

.PARAMETER LogPath
  Ruta al log de eventos. Por defecto storage/logs/solicitudes-eventos.log.
#>
[CmdletBinding()]
param(
  [string]$BaseUrl = "http://127.0.0.1:8000",
  [string]$AuthUser = $env:API_AUTH_USER,
  [string]$AuthPassword = $env:API_AUTH_PASSWORD,
  [string]$LogPath = "storage/logs/solicitudes-eventos.log"
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

function Write-Result {
  param([string]$Name, [bool]$Ok, [string]$Detail = "")
  $status = if ($Ok) { "PASS" } else { "FAIL" }
  $color = if ($Ok) { "Green" } else { "Red" }
  Write-Host "[$status] $Name" -ForegroundColor $color
  if ($Detail) { Write-Host "       $Detail" }
  return [pscustomobject]@{ Name = $Name; Ok = $Ok; Detail = $Detail }
}

function Get-BasicAuthHeader {
  param([string]$User, [string]$Password)
  if (-not $User -or $null -eq $Password) {
    throw "Faltan credenciales. Define API_AUTH_USER y API_AUTH_PASSWORD o pasa -AuthUser/-AuthPassword."
  }
  $pair = "${User}:${Password}"
  $bytes = [System.Text.Encoding]::ASCII.GetBytes($pair)
  $b64 = [Convert]::ToBase64String($bytes)
  return @{ Authorization = "Basic $b64"; Accept = "application/json"; "Content-Type" = "application/json" }
}

function Invoke-Api {
  param(
    [string]$Method,
    [string]$Url,
    [hashtable]$Headers,
    [object]$Body = $null
  )
  try {
    $params = @{
      Method = $Method
      Uri = $Url
      Headers = $Headers
      UseBasicParsing = $true
    }
    if ($null -ne $Body) { $params.Body = ($Body | ConvertTo-Json -Depth 10) }
    $resp = Invoke-WebRequest @params
    $json = $null
    try { $json = $resp.Content | ConvertFrom-Json } catch { $json = $null }
    return @{ Status = [int]$resp.StatusCode; Json = $json; Raw = $resp.Content }
  } catch {
    $status = 0
    $raw = ""
    $json = $null
    if ($_.Exception.Response) {
      $status = [int]$_.Exception.Response.StatusCode.value__
      $reader = New-Object System.IO.StreamReader($_.Exception.Response.GetResponseStream())
      $raw = $reader.ReadToEnd()
      $reader.Close()
      try { $json = $raw | ConvertFrom-Json } catch { $json = $null }
    } else {
      $raw = $_.Exception.Message
    }
    return @{ Status = $status; Json = $json; Raw = $raw }
  }
}

function Get-LogLines {
  param([string]$Path)
  if (-not (Test-Path $Path)) { return @() }
  return Get-Content -Path $Path -ErrorAction Stop
}

function Count-MarkerForCorrelation {
  param([string[]]$Lines, [string]$Marker, [string]$CorrelationId)
  $count = 0
  foreach ($line in $Lines) {
    if ($line -match [regex]::Escape($Marker) -and $line -match [regex]::Escape($CorrelationId)) {
      $count++
    }
  }
  return $count
}

$results = @()

Write-Host "=== Verificación Práctica 3.4 - Arquitectura reactiva y de eventos ===" -ForegroundColor Cyan
Write-Host "BaseUrl: $BaseUrl"
Write-Host "LogPath: $LogPath"
Write-Host ""

# 1. Disponibilidad de API
try {
  $headers = Get-BasicAuthHeader -User $AuthUser -Password $AuthPassword
} catch {
  Write-Host $_.Exception.Message -ForegroundColor Red
  exit 1
}

try {
  $health = Invoke-WebRequest -Uri "$BaseUrl/up" -UseBasicParsing -Method GET
  $results += Write-Result "API disponible (/up)" ($health.StatusCode -eq 200) "HTTP $($health.StatusCode)"
} catch {
  $results += Write-Result "API disponible (/up)" $false $_.Exception.Message
}

# Snapshot de log antes de crear solicitudes
$linesBefore = @(Get-LogLines -Path $LogPath)

# 2. Crear solicitud 1
$create1 = Invoke-Api -Method POST -Url "$BaseUrl/api/solicitudes" -Headers $headers -Body @{ asunto = "Solicitud de revisión de pedido" }
$ok1 = ($create1.Status -eq 201 -and $create1.Json -and $create1.Json.data.solicitud_id -and $create1.Json.data.correlation_id)
$results += Write-Result "Crear solicitud 1 (HTTP 201)" $ok1 "status=$($create1.Status) id=$($create1.Json.data.solicitud_id) correlation_id=$($create1.Json.data.correlation_id)"

# 3. Crear solicitud 2
$create2 = Invoke-Api -Method POST -Url "$BaseUrl/api/solicitudes" -Headers $headers -Body @{ asunto = "Solicitud de actualización de datos" }
$ok2 = ($create2.Status -eq 201 -and $create2.Json -and $create2.Json.data.solicitud_id -and $create2.Json.data.correlation_id)
$results += Write-Result "Crear solicitud 2 (HTTP 201)" $ok2 "status=$($create2.Status) id=$($create2.Json.data.solicitud_id) correlation_id=$($create2.Json.data.correlation_id)"

$diffCorr = $false
if ($ok1 -and $ok2) {
  $diffCorr = $create1.Json.data.correlation_id -ne $create2.Json.data.correlation_id
}
$results += Write-Result "Correlation IDs distintos" $diffCorr "c1=$($create1.Json.data.correlation_id) c2=$($create2.Json.data.correlation_id)"

# 4. Consultar solicitudes
if ($ok1) {
  $get1 = Invoke-Api -Method GET -Url "$BaseUrl/api/solicitudes/$($create1.Json.data.solicitud_id)" -Headers $headers
  $results += Write-Result "Consultar solicitud 1 (HTTP 200)" ($get1.Status -eq 200) "status=$($get1.Status)"
}
if ($ok2) {
  $get2 = Invoke-Api -Method GET -Url "$BaseUrl/api/solicitudes/$($create2.Json.data.solicitud_id)" -Headers $headers
  $results += Write-Result "Consultar solicitud 2 (HTTP 200)" ($get2.Status -eq 200) "status=$($get2.Status)"
}

# 5. Verificar logs por correlation_id
Start-Sleep -Milliseconds 300
$linesAfter = @(Get-LogLines -Path $LogPath)

if ($ok1) {
  $c1 = [string]$create1.Json.data.correlation_id
  $a1 = Count-MarkerForCorrelation -Lines $linesAfter -Marker 'AUDITORIA_REGISTRADA' -CorrelationId $c1
  $n1 = Count-MarkerForCorrelation -Lines $linesAfter -Marker 'NOTIFICACION_SIMULADA' -CorrelationId $c1
  $p1 = Count-MarkerForCorrelation -Lines $linesAfter -Marker 'SOLICITUD_PERSISTIDA' -CorrelationId $c1
  $e1 = Count-MarkerForCorrelation -Lines $linesAfter -Marker 'EVENTO_SOLICITUD_CREADA' -CorrelationId $c1
  $results += Write-Result "Solicitud 1: 1 persistencia / 1 evento / 1 auditoría / 1 notificación" ($p1 -eq 1 -and $e1 -eq 1 -and $a1 -eq 1 -and $n1 -eq 1) "persistida=$p1 evento=$e1 auditoria=$a1 notificacion=$n1"
}
if ($ok2) {
  $c2 = [string]$create2.Json.data.correlation_id
  $a2 = Count-MarkerForCorrelation -Lines $linesAfter -Marker 'AUDITORIA_REGISTRADA' -CorrelationId $c2
  $n2 = Count-MarkerForCorrelation -Lines $linesAfter -Marker 'NOTIFICACION_SIMULADA' -CorrelationId $c2
  $p2 = Count-MarkerForCorrelation -Lines $linesAfter -Marker 'SOLICITUD_PERSISTIDA' -CorrelationId $c2
  $e2 = Count-MarkerForCorrelation -Lines $linesAfter -Marker 'EVENTO_SOLICITUD_CREADA' -CorrelationId $c2
  $results += Write-Result "Solicitud 2: 1 persistencia / 1 evento / 1 auditoría / 1 notificación" ($p2 -eq 1 -and $e2 -eq 1 -and $a2 -eq 1 -and $n2 -eq 1) "persistida=$p2 evento=$e2 auditoria=$a2 notificacion=$n2"
}

# 6. Solicitud inválida
$beforeInvalid = @(Get-LogLines -Path $LogPath)
$invalid = Invoke-Api -Method POST -Url "$BaseUrl/api/solicitudes" -Headers $headers -Body @{ asunto = "" }
$okInvalid = ($invalid.Status -eq 422)
$results += Write-Result "Solicitud inválida devuelve 422" $okInvalid "status=$($invalid.Status)"

Start-Sleep -Milliseconds 200
$afterInvalid = @(Get-LogLines -Path $LogPath)
$newLines = @()
if ($afterInvalid.Count -gt $beforeInvalid.Count) {
  $newLines = $afterInvalid[$beforeInvalid.Count..($afterInvalid.Count - 1)]
}
$invalidMarkers = @($newLines | Where-Object { $_ -match 'SOLICITUD_PERSISTIDA|EVENTO_SOLICITUD_CREADA|AUDITORIA_REGISTRADA|NOTIFICACION_SIMULADA' })
$results += Write-Result "Solicitud inválida no genera eventos" ($invalidMarkers.Count -eq 0) "lineas_nuevas_con_marcadores=$($invalidMarkers.Count)"

# Resumen
$passed = @($results | Where-Object { $_.Ok }).Count
$total = $results.Count
$failed = $total - $passed

Write-Host ""
Write-Host "=== RESUMEN ===" -ForegroundColor Cyan
Write-Host "PASS: $passed / $total"
Write-Host "FAIL: $failed / $total"

if ($failed -gt 0) {
  Write-Host "Resultado final: FAIL" -ForegroundColor Red
  exit 1
}

Write-Host "Resultado final: PASS" -ForegroundColor Green
exit 0
