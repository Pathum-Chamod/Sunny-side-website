# SEYLORI — Private Sri Lanka Tours

Custom **PHP 8 + MySQL** web application for **SEYLORI — Private Sri Lanka Tours**, ready to deploy on **Spaceship Web Hosting (cPanel)**.

## Repository Structure

- `index.html` — Responsive frontend SPA + protected Owner Admin Portal (`#admin`)
- `api/index.php` — PHP 8 REST API router (public bootstrap, enquiries, consultation availability & atomic booking, session auth, and server-enforced RBAC admin endpoints)
- `api/bootstrap.php` — PDO MySQL connection, secure PHP sessions, Turnstile/math spam check, and audit logger
- `api/mailer.php` — Zero-dependency SMTP client (supports Spacemail SSL/STARTTLS + `.ics` calendar invite attachments)
- `api/install.php` — One-time setup screen to create Adeesha Haljothi's Owner login (locks automatically once an Owner exists)
- `api/config.example.php` — Configuration template (copy to `api/config.php` on the server; `api/config.php` is gitignored)
- `database/schema.sql` — MySQL/MariaDB tables (`users`, `pricing_markets`, `seasonal_rates`, `tours`, `enquiries`, `consultations`, `audit_logs`, `site_settings`) and default seed data
- `.htaccess`, `api/.htaccess`, `robots.txt`, `sitemap.xml` — Security rules and SEO basics

---

## Deploying to Spaceship Web Hosting (cPanel)

### 1. Create the MySQL Database
1. Log in to **Spaceship → Hosting Manager → cPanel → Manage My Databases** (or **MySQL Database Wizard**).
2. Create a database (e.g., `seylori_db`), create a database user with a strong password, and grant **All Privileges**.
3. Open **phpMyAdmin**, select your database, go to **Import**, and import `database/schema.sql`.

### 2. Upload Files & Configure `api/config.php`
1. Upload the repository contents into `public_html/` (via cPanel **File Manager**, SFTP, or cPanel **Git™ Version Control**).
2. Copy `api/config.example.php` to `api/config.php` inside `public_html/api/`.
3. Edit `api/config.php` with:
   - Your MySQL database name, username, and password
   - Your live domain URL (`https://yourdomain.com`) and verified business email
   - Your **Spacemail** SMTP credentials (`mail.spacemail.com`, port `465`, `ssl`, `enabled => true`)
   - Optional Cloudflare Turnstile keys (`site_key` / `secret_key`)

### 3. Create Admin Accounts (One-Time Setup)
1. Visit `https://yourdomain.com/api/install.php` in your browser.
2. Create **Adeesha Haljothi's Owner account** (and optionally a **Local Staff** account).
3. As soon as the Owner account is created, `install.php` permanently locks itself. For extra hygiene, you can also delete `api/install.php`.
4. Sign in at `https://yourdomain.com/#admin`.

### 4. Security & Pre-Launch Checklist
- Ensure **Free SSL (HTTPS)** is active in Spaceship, then uncomment the HTTPS redirect in `.htaccess`.
- Replace placeholder Unsplash URLs and add authentic Sri Lanka, Sunny's Garden Hotel (Akurala), and team photos via **Admin → Tour & Media CMS** and **Admin → Contacts, Staff & Phase 2 Gate**.
- Confirm with Adeesha whether provisional AUD rates should stay published or be toggled to `Enquiry Only` in **Admin → Pricing & Market Manager**.
- Keep Phase 2 online payments disabled until legal and merchant approval is complete.
- Configure automated daily backups in cPanel → **Backup**.
