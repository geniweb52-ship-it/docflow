@echo off
rem Lance artisan avec le PHP 8.4 de WAMP (le "php" du PATH est en 8.2, trop ancien).
rem Exemples : .\art serve   |   .\art docflow:totp admin   |   .\art migrate
"C:\wamp64\bin\php\php8.4.15\php.exe" "%~dp0artisan" %*
