@echo off
setlocal
cd /d "%~dp0"

echo ================================================
echo SMART F&B POS - KIEM THU TU DONG
echo ================================================

where python >nul 2>nul
if errorlevel 1 (
  echo [LOI] Chua tim thay Python trong PATH.
  exit /b 1
)

python -m pytest tests ai_module\tests -v
if errorlevel 1 goto :failed

where php >nul 2>nul
if not errorlevel 1 (
  echo.
  echo [PHP] Kiem tra cu phap ma nguon...
  for /r web_pos %%F in (*.php) do (
    if /I not "%%~nxF"=="local.php" php -l "%%F" >nul
    if errorlevel 1 (
      echo [LOI PHP] %%F
      goto :failed
    )
  )
) else (
  echo [BO QUA] Khong co PHP CLI; pytest se danh dau test PHP syntax la skipped.
)

where node >nul 2>nul
if not errorlevel 1 (
  echo.
  echo [JS] Kiem tra cu phap JavaScript...
  node --check web_pos\public\js\pos.js || goto :failed
  node --check web_pos\public\js\order-manage.js || goto :failed
) else (
  echo [BO QUA] Khong co Node.js trong PATH.
)

echo.
echo [HOAN TAT] Cac bai kiem thu da chay deu thanh cong.
exit /b 0

:failed
echo.
echo [THAT BAI] Co bai kiem thu khong dat. Xem dong loi phia tren.
exit /b 1
