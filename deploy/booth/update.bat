@echo off
REM ============================================================
REM  Toll Management - booth PC update (run from a Laragon terminal)
REM  Downloads the latest code and refreshes the caches, so the booth
REM  prints and works like the central server after a deploy.
REM  Run it between shifts: the collection screen is closed for ~1 minute.
REM ============================================================
setlocal
cd /d "%~dp0..\.."

set "BRANCH=dev"

if not exist ".env" (
    echo [ERROR] .env not found. Is this the project folder?
    exit /b 1
)

if not exist ".git" (
    echo [ERROR] This copy was not installed with git clone, so it cannot download updates.
    echo         Clone the project with git once, copy this .env into it, then run this script.
    exit /b 1
)

echo [1/8] Sending the tickets saved on this booth to central (skipped when offline)...
php artisan toll:sync || echo        Could not sync now - the tickets stay safe on this PC.

echo [2/8] Downloading the latest code...
git pull --ff-only origin %BRANCH% || (
    echo [ERROR] Download failed. Check the internet, or files changed by hand on this PC: git status
    exit /b 1
)

echo [3/8] Installing PHP dependencies...
call composer install --no-dev --optimize-autoloader --no-interaction || exit /b 1

echo [4/8] Closing the collection screen during the update...
php artisan down || exit /b 1

echo [5/8] Updating database tables...
php artisan migrate --force || goto :failed

echo [6/8] Clearing old caches...
php artisan optimize:clear || goto :failed
php artisan permission:cache-reset || goto :failed

echo [7/8] Publishing panel assets and caching config, routes and views...
php artisan filament:assets || goto :failed
php artisan optimize || goto :failed

echo [8/8] Opening the collection screen again and downloading the settings...
php artisan up || exit /b 1
php artisan toll:sync || echo        Could not sync now - the scheduler retries every minute.

echo.
echo Done. Close the collection screen (Alt+F4) and open it again with start-collection.bat,
echo       then print a test receipt from Settings.
endlocal
exit /b 0

:failed
echo [ERROR] The update stopped halfway. Opening the collection screen again with what is there.
php artisan up
endlocal
exit /b 1
