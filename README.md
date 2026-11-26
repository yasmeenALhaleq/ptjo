# PTjo (Graduation Project)

PTjo is a static front-end prototype for an offensive security platform. It includes:
- Landing page and industry pages
- Customer dashboard flow (post a security bounty)
- Hacker dashboard and profile pages
- Settings page and demo report seeder

## How to run

This project is **static HTML/JS**. For best results, serve it with a local web server (recommended) so relative paths and scripts work correctly.

### Docker Compose

**Prerequisites:**
1. Download Docker Desktop from [docker.com](https://www.docker.com/products/docker-desktop)
2. Install Docker Desktop for your operating system (Windows, Mac, or Linux)
3. Launch Docker Desktop and wait for it to fully start (you'll see the Docker icon in your system tray/menu bar)
4. Verify Docker is running by opening a terminal and running:
   ```bash
   docker --version
   ```

**Run the application:**
```bash
docker compose up --build -d
```

**Access the application:**
Open `http://localhost:8080/` in your browser and start from `index.html`.

**Stop the container:**
```bash
docker compose down
```

### Windows

**Option 1: Python**
```bash
python -m http.server 5500
```

**Option 2: Node.js (http-server)**
```bash
npm install -g http-server
http-server . -p 5500
```

**Option 3: VS Code Live Server**
- Install "Live Server" extension
- Right-click `index.html` → **Open with Live Server**

Then open `http://localhost:5500/` and start from `index.html`.

### Linux

**Option 1: Python**
```bash
python3 -m http.server 5500
```

**Option 2: Node.js (http-server)**
```bash
npm install -g http-server
http-server . -p 5500
```

**Option 3: PHP (if installed)**
```bash
php -S localhost:5500
```

**Option 4: Using Apache or Nginx**
Configure your web server to serve files from the project directory.

Then open `http://localhost:5500/` and start from `index.html`.

## Main pages

- **Home**: `index.html`
- **Industries**: `Industries/index.html`
  - Finance: `Industries/finance.html`
  - Healthcare: `Industries/healthcare.html`
  - Retail: `Industries/retail.html`
  - Technology: `Industries/technology.html`
- **Customer Dashboard**: `Customer_Dashboard/Customer_Dashboard.html`
- **Hacker Dashboard**: `Hacker_Dashboard/HackerDashboard.html`
- **Customer Profile**: `My_ProfileCustomer/MyProfileC.html`
- **Hacker Profile**: `My_ProfileHacker/MyProfile.html`
- **Settings**: `Settings/Settings.html`
- **Support**: `Resources/Support.html`
- **Contact Us**: `Resources/ContactUs.html`
- **Privacy Policy**: `Legal/PrivacyPolicy.html`
- **Terms of Service**: `Legal/TermsOfService.html`
- **Demo report seeder**: `assets/seed-example-report.html`

> New pages: the Contact Us form is backed by `api/contact_submit.php` and stores messages in the `contact_requests` database table.

## Navigation/linking notes

- The **Products** dropdown generally routes to `Customer_Dashboard/Customer_Dashboard.html?service=...`
- The **Industries** dropdown includes an "All Industries" link to `Industries/index.html`

## Admin dashboard

The admin panel lives at `AD_Page/AD.html`. Signing in with an `admin` account (`LogIn/Login.html`) lands there, and the **Dashboard** / **Profile** buttons in the site nav point to it for admins.

| Tab | What it does |
| --- | --- |
| Overview | Users, open bounties, active engagements, reports to review, platform volume, wallet balances, 14-day sign-ups, recent activity |
| Users | Search / filter customers and pentesters, open a profile (stats, wallet, activity), **suspend / reactivate** |
| Bounties | Browse every bounty; cancel an *open* one (customer and applicants are notified) |
| Engagements | Browse every engagement; cancel an unfinished one **without payment** (both sides are notified) |
| Reports | Read full vulnerability reports; mark *under review*, *reject* (reason required) or *archive* |
| Payments | Read-only: wallet balances, wallet ledger, completed payouts |
| Inbox | Messages from the Contact Us form (`api/contact_submit.php`) with new / reviewed / resolved status |
| Audit log | Every sensitive action, with before / after values and the actor |

The backend is `api/admin/*.php` (all endpoints require role `admin` and a CSRF token on writes; every change is written to `audit_log`). The browser side is `PTJO.admin.*` in `assets/api.js`.
Admins cannot suspend themselves or other admins, and cannot mark anything paid — money only moves through the customer's own pay / top-up actions.

### Creating the admin account

No admin credentials are stored in the repository. Create yours from a terminal (the password prompt is hidden):

```bash
# XAMPP / local PHP
php database/create_admin.php          # Windows XAMPP:  C:\xampp\php\php.exe database\create_admin.php

# Docker
docker compose exec web php database/create_admin.php
```

Password rules: 12+ characters with upper-case, lower-case, a digit and a symbol. Running it again for the same e-mail resets that admin's password. For scripted setups set `PTJO_ADMIN_EMAIL` and `PTJO_ADMIN_PASSWORD` instead of answering the prompts.

## Going live checklist

- **HTTPS.** The session cookie is marked `Secure` automatically when the request is HTTPS (or when `PTJO_COOKIE_SECURE=1`). Serve the site over HTTPS only.
- **Database secrets.** `docker-compose.yml` ships demo passwords (`ptjo_pass`, `root_pass`). Change them, and remove the `3306:3306` port mapping so MySQL isn't reachable from outside.
- **Setup scripts.** `db-init.php` (drops and recreates every table) and `db-test.php` only run for requests that come straight from `localhost`, or when `PTJO_ALLOW_SETUP=1`; anywhere else they answer 404. Don't set that variable on a live server — better, don't deploy these two files at all.
- **Seed data.** `database/seed.mysql.sql` contains demo users, wallets and reports (the demo accounts have unusable placeholder passwords). On a real site keep only the `service_offerings` rows.
- **`.htaccess`.** The root `.htaccess` hides `.git`, `config/`, `database/`, SQL / Markdown / YAML files and directory listings, and `uploads/.htaccess` stops scripts running from the upload folders. Your host must allow `.htaccess` overrides (`AllowOverride All`; XAMPP does by default). On nginx, add the equivalent `location` rules.
- **Suspensions** take effect immediately: a suspended user is signed out on their next request.

## Deploying on Hostinger (shared hosting / hPanel)

Shared hosting has no Docker and no terminal-only tools, so everything below is done from hPanel and phpMyAdmin.

1. **PHP and HTTPS.** In hPanel choose PHP **8.2** (8.1 is the minimum; the code uses `never` return types) with the `pdo_mysql` and `fileinfo` extensions, install the free SSL certificate and turn on **Force HTTPS**.
2. **Database.** *Databases → MySQL Databases*: create a database and a user. Hostinger prefixes both names (for example `u123456789_ptjo`); note them and the password.
3. **Tables.** Open phpMyAdmin for that database → **Import**, and import, in this order, `database/schema.mysql.sql` then `database/seed.production.sql`. Do **not** import `seed.mysql.sql` (demo data) and do not use `db-init.php`.
4. **Code.** Either connect the GitHub repo in hPanel (*Advanced → Git*, branch `main`, deploy into `public_html`, which must be empty for the first deploy) or upload the files with File Manager / FTP. Deploy at the **root of a domain or subdomain**, not in a sub-folder: avatar URLs are stored as `/uploads/...`.
5. **Database credentials.** In File Manager copy `config/db.local.example.php` to `config/db.local.php` and put your database name, user and password in it. That file is git-ignored and `.htaccess` hides the `config/` folder, so the password never goes to GitHub or the web.
6. **Admin account.** On your own computer run `php database/create_admin.php --sql`, type the e-mail and password (hidden), and paste the `INSERT` it prints into phpMyAdmin → SQL → Go. The password is stored only as a hash.
7. **Clean up.** Delete `db-init.php` and `db-test.php` from the server (they answer 404 remotely, but there is no reason to keep them), and the uploaded `.zip` / `.docx` files if they were deployed too.
8. **Check.** Open `https://your-domain/LogIn/Login.html`, sign in with the admin account — you land on `AD_Page/AD.html` — then sign up a test customer, post a bounty, and send a message through Contact Us to see it in the admin Inbox.
