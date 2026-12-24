@echo off
set PHP=%~dp0..\..\php\php.exe
if not exist "%PHP%" set PHP=php
"%PHP%" "%~dp0bin\instalar.php"
pause
