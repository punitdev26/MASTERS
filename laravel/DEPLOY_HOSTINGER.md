# Hostinger Cloud Deployment Guide

This project is a standard Laravel 12 application. It does not use WordPress.

## 1. Prepare Hostinger

In hPanel:

1. Select PHP 8.2 or newer.
2. Enable the required PHP extensions: Ctype, cURL, DOM/XML, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO MySQL, Session, Tokenizer, and JSON.
3. Create a MySQL database and database user. Keep the database name, username, password, and host available.
4. Add or select the domain/subdomain that will run the application.

## 2. Upload the application

Upload and extract the project through hPanel File Manager, Git, or SSH. Do not upload `.env` from a development computer.

For security, configure the domain document root to the project's `public` folder. The application root, `.env`, `vendor`, and `storage` must not be web-accessible.

Example layout:

```text
/home/account/domains/example.com/master-india/       Laravel application
/home/account/domains/example.com/master-india/public Domain document root
```

If the hPanel plan does not allow changing the document root, contact Hostinger support before deployment. Do not expose the Laravel project root as `public_html`.

## 3. Install production dependencies

From the application root over SSH:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
```

The compiled frontend is already included in `public/build`, so Node.js is not required on the server unless the design assets are changed.

## 4. Configure the environment

Create `.env` from `.env.hostinger.example` and update every placeholder:

```bash
cp .env.hostinger.example .env
php artisan key:generate
```

Important production values:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
DB_CONNECTION=mysql
```

Never commit or share the production `.env` file.

## 5. Database and storage

For a new installation with demonstration records:

```bash
php artisan migrate --force
php artisan db:seed --force
```

For a real empty production installation, run only `php artisan migrate --force` and create the first administrator through a secure deployment process. Never seed an existing production database.

Set writable permissions for `storage` and `bootstrap/cache` using the permissions supported by the Hostinger account, then run:

```bash
php artisan storage:link
```

## 6. Optimize and verify

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate:status
```

Visit `https://your-domain.example/up` for Laravel's health response, then sign in and test the dashboard and inventory pages.

If demonstration data was seeded, use:

- Email: `admin@masterindia.in`
- Password: `ChangeMe@123`

Change that password immediately.

## 7. Optional scheduler

Add this cron job in hPanel if scheduled tasks are added later:

```cron
* * * * * cd /home/account/domains/example.com/master-india && php artisan schedule:run >> /dev/null 2>&1
```

## Updating the application

Back up the database and `.env`, upload the changed files, and run:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
