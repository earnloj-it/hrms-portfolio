@echo off
rem Local LIFF preview without LINE (isolated sqlite copy of the demo DB) - dev only, never production.
rem Make the DB first:  copy database\demo.sqlite database\liff-review.sqlite  then  php artisan migrate
rem Open http://localhost:8767/demo-liff/EMPLOYEE_CODE to enter as that employee.
cd /d "%~dp0.."
set PHP_INI_SCAN_DIR=C:\Users\user\.acmehrms-php
set DB_CONNECTION=sqlite
set DB_DATABASE=%CD%\database\liff-review.sqlite
set SESSION_DRIVER=file
set CACHE_STORE=file
rem "liff-serve.cmd photo" = port 8768 with face scan off (photo mode, same as production until deepface has a server)
set PORT=8767
if /i "%1"=="photo" set PORT=8768
rem "liff-serve.cmd mock" = port 8769, face trial mode: enroll + require a face, no matching (no deepface needed)
if /i "%1"=="mock" set PORT=8769
if /i "%1"=="mock" set HR_FACE_MOCK=1
set APP_URL=http://localhost:%PORT%
set DEMO_AUTOLOGIN=1
set APP_ENV=local
set LIFF_ID=local-preview
set LINE_LOGIN_CHANNEL_ID=local-preview
rem Face scan on the backup check-in page: local deepface (docker run -d --name acmehrms-deepface -p 127.0.0.1:5005:5000 serengil/deepface)
if "%1"=="" set HR_FACE_URL=http://127.0.0.1:5005
rem server.php uses getcwd() as the public path
cd public
php -S 127.0.0.1:%PORT% ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
