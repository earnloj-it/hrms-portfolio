@echo off
rem Local preview server on a COPY of real imported data (database\preview.sqlite) - dev only, never production.
rem Make the copy first:  copy database\trial.sqlite database\preview.sqlite
cd /d "%~dp0.."
set PHP_INI_SCAN_DIR=C:\Users\user\.acmehrms-php
set DB_CONNECTION=sqlite
set DB_DATABASE=%CD%\database\preview.sqlite
set SESSION_DRIVER=file
set CACHE_STORE=file
set APP_URL=http://localhost:8766
set DEMO_AUTOLOGIN=1
set APP_ENV=local
rem server.php uses getcwd() as the public path
cd public
php -S 127.0.0.1:8766 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
