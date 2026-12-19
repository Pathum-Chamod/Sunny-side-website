# SEYLORI — Private Sri Lanka Tours

Custom **PHP 8 + MySQL** web application for **SEYLORI — Private Sri Lanka Tours**. This project is not yet ready for production.

## Launch blockers

- Admin email verification and password recovery require the database migration, secure configuration, an operational scheduled worker and verified email delivery. Obtain an independent security review before relying on them publicly. Protect each admin mailbox with its own strong password and MFA; email verification is weaker when the same mailbox also receives recovery links.
- Consultation requests require manual availability checks and a real meeting link entered by the team. Test email delivery and the complete workflow on the actual hosting environment; this is not an automatic scheduling integration.
- Privacy, cancellation, booking terms and operator identity require business and legal review before launch, including the enquiry-only phase.
- Email delivery, enquiry processing, backups and restoration must be tested on the actual hosting environment. Enquiries remain in the dashboard when SMTP fails; visitors are told to contact the team and failures are logged.
- The frontend does not yet render a Cloudflare Turnstile widget. Do not configure Turnstile keys until its frontend integration is complete; the existing fixed arithmetic question is not robust spam protection.
- Verify image rights and business claims, complete accessibility and SEO checks, and replace the Tailwind development CDN for production.

## Repository Structure

- `index.html` — Responsive frontend SPA + protected Owner Admin Portal (`#admin`)
- `api/index.php` — PHP 8 REST API router (public bootstrap, enquiries, consultation requests, session auth, and server-enforced RBAC admin endpoints)
- `api/bootstrap.php` — PDO MySQL connection, secure PHP sessions, Turnstile/math spam check, and audit logger
- `api/auth.php`, `api/recovery-worker.php`, `reset.html` — email verification, password recovery, scheduled delivery and reset page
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
4. Import `database/auth_migration.sql` **once** for both new and existing installations. It adds authentication tables and a required trigger. It requires ALTER and TRIGGER privileges. MySQL DDL is not transactional: if import fails, stop and inspect before retrying.
5. For an existing installation, back up the database first and import `database/consultation_migration.sql`; do not recreate or overwrite the database. Existing consultation entries are preserved.

### 2. Upload Files & Configure `api/config.php`
1. Upload the repository contents into `public_html/` (via cPanel **File Manager**, SFTP, or cPanel **Git™ Version Control**).
2. Copy `api/config.example.php` to `api/config.php` inside `public_html/api/`.
3. Edit `api/config.php` with:
   - Your MySQL database name, username, and password
   - Your live domain URL (`https://yourdomain.com`) and verified business email
   - Your **Spacemail** SMTP credentials (`mail.spacemail.com`, port `465`, `ssl`, `enabled => true`)
   - Leave Cloudflare Turnstile keys empty until the frontend integration is complete.
   - Add `security.auth_secret`: a separate, random secret of at least 32 bytes (for example, generate one privately with `openssl rand -hex 32`). Keep it secret and backed up; changing it invalidates outstanding codes and recovery links.
   - Set `security.password_reset_url` to the fixed, public HTTPS address of `reset.html`, without a query string or fragment. Never use a request-provided host.
4. In cPanel **Cron Jobs**, run the hosting account's PHP CLI with the absolute path to `api/recovery-worker.php` once per minute. Ask Spaceship for the correct PHP executable and account path if needed. The worker must be CLI-only and must have access to the same configuration and database as the website.
5. Test the worker, SMTP, password reset and email verification on a private staging copy before deployment. An accepted SMTP message does not prove inbox delivery. Check worker/server logs and verify that emails actually arrive.

### 3. Create Admin Accounts (One-Time Setup)
1. Visit `https://yourdomain.com/api/install.php` in your browser.
2. Set `security.allow_install_route` to `true` temporarily in `api/config.php`, then create the Owner account (and optionally a Local Staff account).
3. As soon as the Owner account is created, `install.php` locks itself. Set `allow_install_route` back to `false` and delete `api/install.php`.
4. Sign in at `https://yourdomain.com/#admin`.

### 4. Security & Pre-Launch Checklist
- Ensure **Free SSL (HTTPS)** is active in Spaceship, then uncomment the HTTPS redirect in `.htaccess`.
- Replace placeholder Unsplash URLs and add authentic Sri Lanka, Sunny's Garden Hotel (Akurala), and team photos via **Admin → Tour & Media CMS** and **Admin → Contacts, Staff & Phase 2 Gate**.
- Planning rates are not public. After business approval, the Owner can mark a market's rates `Confirmed` and check `Published` in **Admin → Pricing & Market Manager**. Unconfirmed rates remain hidden even if an older database has them marked published.
- Keep Phase 2 online payments disabled until legal and merchant approval is complete.
- Configure automated daily backups in cPanel → **Backup**.
- Test that reset tokens expire and cannot be reused, disabling an account revokes sessions, staff cannot edit prices, and email delivery failure does not authenticate users. Password reset and email verification depend on the administrator's mailbox remaining accessible.
- Reset passwords must contain at least 12 characters, an uppercase A–Z letter and a digit, and cannot exceed 72 UTF-8 bytes. Existing passwords are not changed by this rule.

### Handling a consultation
1. A visitor sends a preferred time and timezone. The request is pending, not a confirmed booking.
2. The team checks availability in **Admin → Booking & Enquiry Pipeline** and creates a real meeting in Teams or another provider.
3. Paste its HTTPS link into that request and select **Save and email confirmation**. The requested time is confirmed only when the email is accepted by SMTP. If delivery fails, the link is saved and the request remains pending; fix SMTP and retry. Sending again emails the guest again.
4. If the time is unsuitable or has passed, contact the guest to agree on another time. There is no automatic rescheduling or calendar integration.

### Bank transfers
1. The Owner can open **Admin → Contacts, Staff & Phase 2 Gate → Bank Transfer Details**. Both accounts and the public section are hidden by default.
2. Enter and verify the bank name, account holder, account number or IBAN, currency and any needed routing or transfer instructions. Never enter banking passwords, PINs or credentials.
3. Select the primary account, the secondary account, or both, and enable the public section. Save to display the selected details on the Pricing page; turn the public section off to hide both without deleting them. Only Owners can view unpublished details or make changes.
4. Transfers happen outside the website. Staff must verify each payment manually; the website does not collect card details or automatically verify transfers. Independently confirm bank details with guests before requesting payment and obtain legal and business approval for the payment process.

### Logo and favicon
The supplied Seylori artwork is the default logo and favicon. An Owner can upload a JPG, PNG or WebP logo and a square PNG favicon under **Admin → Contacts, Staff & Phase 2 Gate**. Click **Save Contact & Media Settings** after uploading. Clear a field and save to restore the default. SVG uploads are not accepted; export them as PNG first. Ensure `uploads/.htaccess` is deployed and Apache honors it, including for any SVGs uploaded by an earlier version. Visitors may need to refresh if their browser caches an older icon.

### Home page hero image
The default hero is an AI-generated, photorealistic composite, not a photograph of an actual location. An Owner can upload a JPG, PNG or WebP under **Admin → Contacts, Staff & Phase 2 Gate → Home Page Hero Image** and then click **Save Contact & Media Settings**. Use a wide image, up to 5 MB, with the subject toward the center or right. Clear the field and save to restore the default image. Verify the rights and accuracy of replacement images before publishing.

### Guest review book
The book on **Why SEYLORI** starts empty. Before uploading, obtain permission from guests and review every page for contact details, signatures, photographs and other personal information; crop or redact as appropriate. Uploaded files are publicly accessible immediately, even before the book is saved. Do not upload unapproved originals. The supplied scans have not been included for this reason.

In **Admin → Contacts, Staff & Phase 2 Gate → Guest Review Book**, the Owner can add up to 100 approved JPG, PNG or WebP images (5 MB each), enter dates exactly as written, reorder pages and save. Leave uncertain dates blank. Convert HEIC files to JPEG before upload. Image processing must preserve the original handwriting and dates; do not generate or invent reviews or dates. Removing a page hides it from the book but does not delete the publicly accessible uploaded file; remove that file from hosting separately if necessary. No database migration is needed for the book.
