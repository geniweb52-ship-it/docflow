# Serveur de développement rapide de l'API DocFlow (Windows).
#
# Pourquoi pas « php artisan serve » ? Il relance PHP sans les options passées en ligne de commande :
# Xdebug reste actif et OPcache désactivé, ce qui ajoute 0,2 à 0,4 s à chaque appel de l'API.
# Ici, PHP tourne sans Xdebug, avec OPcache (le code modifié est pris en compte immédiatement).
#
# Usage :  .\serve.ps1            (port 8000)
#          .\serve.ps1 -Port 8001
#          .\serve.ps1 -Debug     (avec Xdebug, pour déboguer pas à pas)

param(
    [int]$Port = 8000,
    [switch]$Debug,
    [string]$Php = $(if (Test-Path 'C:\wamp64\bin\php\php8.4.15\php.exe') { 'C:\wamp64\bin\php\php8.4.15\php.exe' } else { 'php' })
)

$xdebug = if ($Debug) { 'debug' } else { 'off' }
$router = Join-Path $PSScriptRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'

Write-Host "API DocFlow : http://127.0.0.1:$Port  (Xdebug : $xdebug, OPcache : actif)  —  Ctrl+C pour arrêter"
Push-Location (Join-Path $PSScriptRoot 'public')
try {
    & $Php -d "xdebug.mode=$xdebug" -d opcache.enable_cli=1 -d opcache.validate_timestamps=1 -d opcache.revalidate_freq=0 -S "127.0.0.1:$Port" $router
}
finally {
    Pop-Location
}
