# Master India Inventory System

A Laravel 12 inventory and master-data application for Master India. It is designed for Hostinger Cloud hosting with a MySQL database and a production-built frontend.

## Included modules

- Dashboard with total scrap, dross, mother coil, and baby product stock
- Inventory ledger with date, production-line, category, and search filters
- Bucket summary by stock category, item/type, and production line
- CSV export and inward, produced, outward, and used stock movements
- Baby coil products with configurable parameters
- Mother coil products, production lines, raw materials and variants
- Dross types and dross items
- Customers, suppliers, and staff
- Create, create-and-add-another, edit, delete, status controls, and audit logging
- Responsive admin interface for desktop, tablet, and mobile

## Technology

- PHP 8.2+
- Laravel 12
- MySQL 8+ in production; SQLite supported for local development
- Blade, Tailwind CSS 4, Vite, and vanilla JavaScript

## Local setup

```bash
composer install
copy .env.example .env
php artisan key:generate
```

For a quick local run, set `DB_CONNECTION=sqlite`, create `database/database.sqlite`, then run:

```bash
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`.

Demo administrator account:

- Email: `admin@masterindia.in`
- Password: `ChangeMe@123`

Change the administrator password immediately after first deployment. The demo seed should not be run on an existing production database.

## Quality checks

```bash
php artisan test
npm run build
composer validate --strict
```

## Deployment

Follow [DEPLOY_HOSTINGER.md](DEPLOY_HOSTINGER.md) for the Hostinger Cloud deployment procedure. The domain document root must point to Laravel's `public` directory.
