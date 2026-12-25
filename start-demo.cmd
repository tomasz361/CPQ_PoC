@echo off
rem Starts the demo on this computer only: http://127.0.0.1:8085
cd /d "%~dp0"
set "PHP=php"
if exist "..\.tools\php\php.exe" set "PHP=..\.tools\php\php.exe"
if not exist .env.local "%PHP%" -r "file_put_contents('.env.local', 'APP_SECRET='.bin2hex(random_bytes(32)).PHP_EOL);"
"%PHP%" bin/console cache:clear -q || exit /b 1
"%PHP%" bin/console app:setup || exit /b 1
echo Open http://127.0.0.1:8085 and sign in as sales / downlight-demo
"%PHP%" -S 127.0.0.1:8085 -t public router.php
