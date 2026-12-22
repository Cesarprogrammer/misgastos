# Respaldo diario de la base de datos misgastos (SQL Server).
# Lo ejecuta la tarea programada "misgastos - respaldo diario". También se puede correr a mano:
#   powershell -ExecutionPolicy Bypass -File scripts\backup-db.ps1
# Conserva los respaldos de los últimos $KeepDays días.
param(
    [string]$Server = 'localhost',
    [string]$Database = 'misgastos',
    [string]$Folder = 'C:\Respaldos\misgastos',
    [int]$KeepDays = 30
)

$ErrorActionPreference = 'Stop'
$log = Join-Path $Folder 'respaldo.log'

try {
    if (-not (Test-Path $Folder)) { New-Item -ItemType Directory -Path $Folder -Force | Out-Null }

    $file = Join-Path $Folder ("{0}_{1:yyyy-MM-dd_HHmm}.bak" -f $Database, (Get-Date))
    $conn = New-Object System.Data.SqlClient.SqlConnection "Server=$Server;Database=master;Integrated Security=True;TrustServerCertificate=True"
    $conn.Open()
    $cmd = $conn.CreateCommand()
    $cmd.CommandTimeout = 600
    $cmd.CommandText = "BACKUP DATABASE [$Database] TO DISK = @file WITH INIT, COMPRESSION, CHECKSUM, NAME = @name"
    [void]$cmd.Parameters.AddWithValue('@file', $file)
    [void]$cmd.Parameters.AddWithValue('@name', "$Database respaldo completo")
    [void]$cmd.ExecuteNonQuery()
    $conn.Close()

    Get-ChildItem $Folder -Filter "$Database*.bak" |
        Where-Object { $_.LastWriteTime -lt (Get-Date).AddDays(-$KeepDays) } |
        Remove-Item -Force

    Add-Content $log ("{0:yyyy-MM-dd HH:mm}  OK     {1}" -f (Get-Date), $file)
}
catch {
    Add-Content $log ("{0:yyyy-MM-dd HH:mm}  ERROR  {1}" -f (Get-Date), $_.Exception.Message)
    exit 1
}
