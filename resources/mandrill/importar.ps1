<#
.SYNOPSIS
    Crea o actualiza en Mailchimp Transactional (Mandrill) las plantillas de resources/mandrill.

.DESCRIPTION
    Lee la API key de MAIL_PASSWORD en el archivo .env indicado (por defecto .env.production,
    que está en .gitignore) sin imprimirla. Para cada plantilla de plantillas.json consulta
    templates/info: si ya existe la actualiza (templates/update), si no la crea (templates/add).
    Las plantillas quedan publicadas y con merge language Handlebars, que se indica al enviar.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File resources/mandrill/importar.ps1
    powershell -ExecutionPolicy Bypass -File resources/mandrill/importar.ps1 -EnvFile .env.production -Solo canje-confirmado
#>
param(
    [string] $EnvFile = (Join-Path $PSScriptRoot '..\..\.env.production'),
    [string] $Solo = ''
)

$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$api = 'https://mandrillapp.com/api/1.0'

$keyLine = Get-Content $EnvFile | Where-Object { $_ -match '^MAIL_PASSWORD=' } | Select-Object -First 1
$key = ($keyLine -replace '^MAIL_PASSWORD=', '').Trim().Trim('"')
if (-not $key) {
    throw "No hay MAIL_PASSWORD en $EnvFile"
}

$manifest = Get-Content (Join-Path $PSScriptRoot 'plantillas.json') -Raw -Encoding UTF8 | ConvertFrom-Json

function Invoke-Mandrill([string] $endpoint, [hashtable] $body) {
    $body['key'] = $key
    $json = $body | ConvertTo-Json -Depth 10 -Compress
    $bytes = [Text.Encoding]::UTF8.GetBytes($json)

    return Invoke-RestMethod -Method Post -Uri "$api/$endpoint" -Body $bytes -ContentType 'application/json; charset=utf-8'
}

foreach ($plantilla in $manifest.plantillas) {
    if ($Solo -and $plantilla.slug -ne $Solo) {
        continue
    }

    $html = Get-Content (Join-Path $PSScriptRoot $plantilla.archivo) -Raw -Encoding UTF8
    $datos = @{
        name = $plantilla.slug
        from_email = $manifest.from_email
        from_name = $manifest.from_name
        subject = $plantilla.asunto
        code = $html
        publish = $true
        labels = @('plan-fidelizacion')
    }

    $existe = $true
    try {
        Invoke-Mandrill 'templates/info.json' @{ name = $plantilla.slug } | Out-Null
    } catch {
        $existe = $false
    }

    if ($existe) {
        Invoke-Mandrill 'templates/update.json' $datos | Out-Null
        Write-Output "actualizada: $($plantilla.slug)"
    } else {
        Invoke-Mandrill 'templates/add.json' $datos | Out-Null
        Write-Output "creada:      $($plantilla.slug)"
    }
}
