@echo off
chcp 65001 >nul
cd /d "%~dp0pos-prototipo" || (echo No encuentro la carpeta pos-prototipo & pause & exit /b 1)
set XAMPP=C:\xampp
if not exist "%XAMPP%\php\php.exe" set /p XAMPP=Carpeta donde esta instalado XAMPP [C:\xampp]: 
if not exist "%XAMPP%\php\php.exe" (echo No encuentro XAMPP en "%XAMPP%". Instalalo desde https://www.apachefriends.org & pause & exit /b 1)
set XPHP=%XAMPP%\php\php.exe
echo === Medicion de la venta completa (RNF-R-1: p95 ^<= 1 s). Apache y MySQL en verde. ===
echo Cada venta: 3 escaneos + registro con pago mixto, en la Tienda Centro del Negocio 1.
echo Al terminar, corre 2_preparar_xampp.bat para dejar los datos de la demo limpios.
set BASE_URL=
set /p BASE_URL=URL [http://localhost/pos-multisede/public]: 
if "%BASE_URL%"=="" set BASE_URL=http://localhost/pos-multisede/public
set RATE=
set /p RATE=Ventas por segundo [2]: 
if "%RATE%"=="" set RATE=2
set DURACION=
set /p DURACION=Duracion [1m para ensayar; 5m para el resultado]: 
if "%DURACION%"=="" set DURACION=1m
"%XPHP%" artisan poc:caja 2 20000
for /f %%t in ('call "%XPHP%" artisan poc:token') do set TOKEN=%%t
cd /d "%~dp0poc\poc2_carga"
if not exist resultados mkdir resultados
for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd_HHmm"') do set FECHA=%%i
k6 run --no-usage-report -e BASE_URL=%BASE_URL% -e TOKEN=%TOKEN% -e SEDE=2 -e RATE=%RATE% -e DURATION=%DURACION% --summary-export resultados\venta_%FECHA%.json venta.js
echo.
echo Resultado guardado en poc\poc2_carga\resultados\venta_%FECHA%.json
echo Para el informe: p95 de http_req_duration{name:venta}, ventas_registradas, errores, CPU y RAM del PC.
pause
