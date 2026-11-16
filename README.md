# Real Property Tax Management System (RPTMS)

## Project Description
This system is designed to manage property records within a municipality. It streamlines the process of property,
The goal is to improve efficiency, accuracy, and accessibility of property data for local government units (LGUs).

---

## Tech Stack
- **Frontend:** Vue.js + Tailwind CSS
- **Backend:** Laravel (PHP Framework)
- **Database:** MySQL
- **Authentication:** JWT + RBAC
- **Charts & Reports:** Chart.js
- **Development Environment:** XAMPP

---

## Installation Guide

### 1. Clone the Repository
```bash
git clone https://github.com/rptms---pm.git
cd rptms---pm
```

2. Backend Setup (Laravel)
cd backend
composer install
cp .env.example .env
php artisan key:generate

3. Configure Database
Open .env
Set:
DB_DATABASE=your_db
DB_USERNAME=root
DB_PASSWORD=

4. Run Migrations
php artisan migrate

5. Start Backend Server
php artisan serve

### Automatic Annual Tax Bills

Missing annual bills for active taxable properties are checked daily at 12:15 a.m. Asia/Manila. This creates bills only; it does not issue SOAs or record payments. The Laravel scheduler must be running: use `php artisan schedule:work` in a separate local terminal, or configure the production task scheduler to run `php artisan schedule:run` every minute.

Revenue Clerks can preview and run quarterly SOA generation from the Revenue SOA screen. The batch includes unpaid current-quarter installments and arrears, skips paid installments, existing active SOAs, and properties already processed for that quarter. Cashier advance SOAs remain request-based, and penalty SOAs still require Treasurer approval.

Set `DEMO_USERS_PASSWORD` in the backend environment before running the demo user seeder.

6. Frontend Setup (Vue)
cd frontend
npm install
npm run dev

Team Member (RPTMS)
Payago, Joseph Francois S. - Leader
Abellano, Vince A - Member
Julia, Vincent L - Member

