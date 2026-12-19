# Copia fuera del homelab: trae por scp los respaldos de staging que falten en
# esta PC, verifica su sha256 y borra los locales de mas de $Dias dias.
# Corre desde la tarea programada "condo-staging traer respaldos" (ver README).
param(
    [string]$Servidor = 'gerd@192.168.0.12',
    [string]$Llave = "$HOME\.ssh\condo_homelab_ed25519",
    [string]$Origen = '/var/backups/condo-staging',
    [string]$Destino = "$HOME\Respaldos\condo-staging",
    [int]$Dias = 30
)

$ErrorActionPreference = 'Stop'
$ssh = "$env:SystemRoot\System32\OpenSSH\ssh.exe"
$scp = "$env:SystemRoot\System32\OpenSSH\scp.exe"
$opciones = @('-i', $Llave, '-o', 'IdentitiesOnly=yes', '-o', 'BatchMode=yes')

New-Item -ItemType Directory -Force $Destino | Out-Null
$log = Join-Path $Destino 'traer-respaldos.log'
function Write-Log([string]$texto) {
    "$(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') $texto" | Out-File -Append -Encoding utf8 $log
    Write-Output $texto
}

try {
    $remotos = & $ssh @opciones $Servidor "ls -1 $Origen/*.dump"
    if ($LASTEXITCODE -ne 0) { throw "ssh devolvio $LASTEXITCODE al listar $Origen" }

    $nuevos = 0
    foreach ($remoto in $remotos) {
        $nombre = $remoto.Split('/')[-1]
        $local = Join-Path $Destino $nombre
        if (Test-Path $local) { continue }

        $temporal = Join-Path $Destino '.parcial'
        New-Item -ItemType Directory -Force $temporal | Out-Null
        & $scp @opciones -p -q "${Servidor}:$remoto" "${Servidor}:$remoto.sha256" $temporal
        if ($LASTEXITCODE -ne 0) { throw "scp devolvio $LASTEXITCODE con $nombre" }

        $esperado = ((Get-Content (Join-Path $temporal "$nombre.sha256")) -split '\s+')[0]
        $obtenido = (Get-FileHash -Algorithm SHA256 (Join-Path $temporal $nombre)).Hash
        if ($esperado -ne $obtenido.ToLower()) { throw "sha256 distinto en $nombre" }

        Move-Item (Join-Path $temporal "$nombre.sha256") $Destino
        Move-Item (Join-Path $temporal $nombre) $Destino
        $nuevos++
        Write-Log "Copiado y verificado: $nombre"
    }

    $limite = (Get-Date).AddDays(-$Dias)
    Get-ChildItem $Destino -File -Filter '*.dump*' |
        Where-Object { $_.LastWriteTime -lt $limite } |
        ForEach-Object { Remove-Item $_.FullName; Write-Log "Borrado por antiguedad: $($_.Name)" }

    Write-Log "OK: $nuevos respaldos nuevos; $(@(Get-ChildItem $Destino -Filter '*.dump').Count) en total."
}
catch {
    Write-Log "FALLO: $_"
    exit 1
}
finally {
    Remove-Item -Recurse -Force (Join-Path $Destino '.parcial') -ErrorAction SilentlyContinue
}
