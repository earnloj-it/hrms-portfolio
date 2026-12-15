@echo off
rem Local demo server (isolated sqlite demo DB) - dev only. Seed first:
rem   set DB_CONNECTION=sqlite ^& set DB_DATABASE=...\database\demo.sqlite ^& php artisan migrate --seed ^& php artisan db:seed --class=DemoSeeder
cd /d "%~dp0.."
set PHP_INI_SCAN_DIR=C:\Users\user\.acmehrms-php
set DB_CONNECTION=sqlite
set DB_DATABASE=%CD%\database\demo.sqlite
set SESSION_DRIVER=file
set CACHE_STORE=file
set APP_URL=http://localhost:8765
set DEMO_AUTOLOGIN=1
set APP_ENV=local
rem server.php uses getcwd() as the public path
cd public
php -S 127.0.0.1:8765 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
