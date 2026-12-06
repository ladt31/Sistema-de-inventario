@echo off
REM Farma Descuento: enciende el sistema en Docker y abre el navegador
cd /d "%~dp0"
docker compose up -d --build
if errorlevel 1 (
    echo.
    echo No se pudo iniciar. Revisa que Docker Desktop este abierto.
    pause
    exit /b 1
)
echo.
echo Sistema:    http://localhost:8080/farmadescuento/
echo phpMyAdmin: http://localhost:8081/
start "" http://localhost:8080/farmadescuento/
pause
