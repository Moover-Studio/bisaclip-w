@echo off
title Update BisaClip
rem Update BisaClip ke versi terbaru dari GitHub tanpa menyentuh data (preset, musik, project, hasil render).
rem Biasanya selesai dalam hitungan detik. Cek & pasang ulang semua kebutuhan:  "Update BisaClip.bat" -Full
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0install\update-windows.ps1" %*
if errorlevel 1 (
  echo.
  pause
) else (
  echo.
  echo Jendela ini tertutup sendiri dalam 15 detik, atau tekan tombol apa saja.
  timeout /t 15 >nul
)
