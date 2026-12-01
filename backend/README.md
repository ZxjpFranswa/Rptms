# RPTMS API (Laravel 11 + MySQL)

Backend for [OG-frontend](../OG-frontend).

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# Configure DB_* in .env, then:
php artisan migrate --seed
php artisan serve
```

API base URL: `http://localhost:8000/api`

Set `DEMO_USERS_PASSWORD` in `.env` before seeding demo users.

To configure taxpayer accounts from a private local JSON file, set `TAXPAYER_SETUP_FILE` in `.env` and run `php setup_taxpayer_accounts.php` from the backend directory. Each JSON record must include `username`, `first_name`, `last_name`, `email`, `tin`, `contact`, `address`, `intake_ref`, and `td_number`; `middle_name` and `alt_username` are optional. Keep the JSON file outside version control.

## Docker

```bash
docker compose up -d mysql
# Run composer install and migrate on host or in api container
```

## Tests

```bash
php artisan test
```
