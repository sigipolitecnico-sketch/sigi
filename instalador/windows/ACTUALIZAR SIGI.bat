@echo off
title SIGI - Actualizar
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0sistema\actualizar.ps1"
