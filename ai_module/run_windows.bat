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
python -m pip install --upgrade pip
python -m pip install -r requirements.txt
if errorlevel 1 exit /b 1
python -m uvicorn app.main:app --host 127.0.0.1 --port 8000
