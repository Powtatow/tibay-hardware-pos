@echo off
rem Opens the app to phones and tablets on the same WiFi.
rem Close dev.cmd first: both use port 8000, and dev.cmd's live-reload files only work on this PC.
rem Only use this on a WiFi you trust: anyone on it can reach the login page.
cd /d "%~dp0"
set "PATH=%USERPROFILE%\.config\herd-lite\bin;%PATH%"

echo Building the app for phones (takes about a minute)...
call npm run build || goto :error
if exist public\hot del public\hot

echo.
echo On a phone connected to the same WiFi, open one of these:
powershell -NoProfile -Command "Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' } | ForEach-Object { '   http://' + $_.IPAddress + ':8000' }"
echo.
echo If the phone can't connect, allow "php" through Windows Firewall (Private networks).
echo Keep this window open while people use the app. Close it to stop sharing.
echo.
php artisan serve --host=0.0.0.0 --port=8000
goto :eof

:error
echo Build failed. Run "npm install" first, then try again.
pause
