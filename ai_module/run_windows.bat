@echo off
setlocal
cd /d "%~dp0"
if not exist .env (
    echo Chua co file .env. Hay sao chep .env.example thanh .env va dien cau hinh truoc.
    pause
    exit /b 1
)
if not exist .venv\Scripts\python.exe (
    py -3 -m venv .venv
    if errorlevel 1 exit /b 1
)
call .venv\Scripts\activate.bat
python -c "import fastapi, uvicorn, pymysql" >nul 2>&1
if errorlevel 1 (
    python -m pip install -r requirements.txt
    if errorlevel 1 exit /b 1
)
set "AI_PORT=8000"
for /f "tokens=1,* delims==" %%A in ('findstr /B /I "AI_PORT=" .env') do set "AI_PORT=%%B"
echo AI service: http://127.0.0.1:%AI_PORT%/health
python -m uvicorn app.main:app --host 127.0.0.1 --port %AI_PORT%
pause
