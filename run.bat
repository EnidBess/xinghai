@echo off
chcp 65001 >nul
cd /d "%~dp0"

echo ============================================================
echo   星海运维服务平台 启动
echo   主站        http://127.0.0.1:9101
echo   合作方网关  http://127.0.0.1:9102
echo ============================================================
echo.

if not exist "..\php81\php.exe" (
    echo [错误] 未找到便携 PHP：..\php81\php.exe
    pause
    exit /b 1
)

echo 正在启动主站 9101 ...
start "xhitsm-main-9101" /b "..\php81\php.exe" -S 127.0.0.1:9101 -t public

echo 正在启动合作方网关 9102 ...
start "xhitsm-bridge-9102" /b "..\php81\php.exe" -S 127.0.0.1:9102 -t "..\partner-xhitsm-bridge\public"

echo.
echo 两个服务已在后台运行。
echo   主站        http://127.0.0.1:9101/index.php
echo   合作方网关  http://127.0.0.1:9102/index.php
echo.
echo 关闭服务：在任务管理器中结束对应的 php.exe 进程，
echo           或执行 netstat -ano ^| findstr :9101 找到 PID 后 taskkill /PID ^<PID^> /F
echo.
pause
