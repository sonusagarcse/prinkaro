# PrintKaro – Scan. Upload. Pay. Print.

**AI-Powered Digital Cyber Cafe & Automated Printing Management Platform**

## Tech Stack
- **Backend:** PHP 8.2+, Laravel 12, MySQL/MariaDB, Laravel Sanctum
- **Frontend:** Blade, Bootstrap 5, Bootstrap Icons, Chart.js
- **Desktop Print Agent:** Python 3.12, PySide6, pywin32, PyMuPDF, psutil, PyInstaller
- **Payments:** Razorpay Orders, Checkout Verification, Idempotent Webhooks & Refunds

## Documentation
- [System Architecture](docs/architecture.md)
- [Database Schema & ER Diagram](DATABASE_SCHEMA.md)
- [REST API Documentation](API_DOCUMENTATION.md)
- [Installation Guide](docs/installation.md)
- [Production Deployment Guide](docs/deployment.md)
- [User Guide](docs/user-guide.md)

## Running Automated Tests
```bash
# Laravel Backend & API Tests
php artisan test

# Python Print Agent Tests
python-agent\.venv\Scripts\pytest.exe python-agent\tests -v
```
