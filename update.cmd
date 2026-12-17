@echo off
rem Update cepat lewat terminal (padanan "bash install/update-mac.sh" di Mac). Dari folder aplikasi:
rem   PowerShell:  .\update          Command Prompt:  update
rem   Opsi: -Full (cek & pasang ulang semua kebutuhan), -WithLibrary (pasang library tim dari Downloads)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0install\update-windows.ps1" %*
