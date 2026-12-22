# Noesis Ventures

Website for Noesis Ventures, a fictional early-stage venture capital fund investing in frontier technology (course project).

## Pages
`index`, `about`, `portfolio`, `team`, `news`, `careers`, `contact`, `newsletter`, `privacy`, an `article.php` page, and a `404` page.

## Stack
- Static HTML, one shared stylesheet (`style.css`) and small scripts (`main.js`, `content.js`)
- PHP and MySQL for the contact form, newsletter sign-ups and the admin panel (`admin/`)

## Features
- Portfolio, team and news loaded from the database, with filters and an interactive map; static HTML is the fallback if the database is empty
- Newsletter double opt-in with confirmation and unsubscribe links; confirmation emails for pitches
- Admin: board for form submissions (status and notes) and newsletter subscribers, analytics charts, CSV export. Sectors and stages are built in.
- Cookie banner and privacy policy; page-view analytics only run after consent and store no IP addresses

## Run it locally (XAMPP)
1. Copy the folder into `htdocs` and start Apache and MySQL.
2. In phpMyAdmin create a database called `VC_database`, then import `schema.sql` and then `seed.sql` (sample portfolio, team and articles). Both files can be re-run safely.
3. Database settings are in `config.php` (defaults: localhost, root, blank password). They can be overridden with the environment variables `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASS`.
4. Open `http://localhost/noesis-ventures/`.

## Email in development
Emails are also written to `logs/mail.log`, so you can open confirmation links without a mail server. Optional settings: `MAIL_FROM`, `SITE_URL`, `TEAM_EMAIL`, `MAIL_LOG`.

## Admin panel
`/admin/login.php`. The password is stored as a hash in `auth_config.php` (`ADMIN_PASSWORD_HASH`); the comment there shows how to generate a new one. Change the default before any real deployment.

## Before going live
- Replace `https://noesis.vc` in `sitemap.xml` and `robots.txt` with the real domain.
- Replace the sample portfolio, team and careers content with real content.

## Change log
Every change to the site is recorded in `change_log.xlsx`.
