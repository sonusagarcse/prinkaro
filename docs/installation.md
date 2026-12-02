# PrintKaro – Local & Server Installation Guide

## Prerequisites
- PHP 8.2+ (extensions: `pdo_mysql`, `mbstring`, `openssl`, `gd`, `fileinfo`, `curl`, `zip`, `bcmath`)
- Composer 2.x
- MySQL 8.0+ or MariaDB 10.4+
- Python 3.12+ (for Windows Print Agent)

## 1. Laravel SaaS Setup
```bash
composer install
cp .env.example .env
php artisan key:generate
```
Configure `DB_*` and `RAZORPAY_*` in `.env`, then run:
```bash
php artisan migrate --seed
php artisan printkaro:create-admin --email=admin@printkaro.in
```

## 2. Python Windows Print Agent Setup
```powershell
cd python-agent
python -m venv .venv
.\.venv\Scripts\pip.exe install -r requirements.txt
.\.venv\Scripts\python.exe main.py
```

### Build Windows EXE
```powershell
.\.venv\Scripts\python.exe build.py
# Output: python-agent\dist\PrintKaro-Agent.exe
```
