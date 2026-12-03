@echo off
rem Starts the app (Laravel server + Vite). PHP from the php.new install folder.
cd /d "%~dp0"
set "PATH=%USERPROFILE%\.config\herd-lite\bin;%PATH%"
php artisan dev
