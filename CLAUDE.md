# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

Symfony 7.4 LTS (PHP >= 8.4) registration app for an annual international judo competition (ITP) and training camp (ITC) run by the Thüringer Judoverband. Clubs register an account, add contestants and officials, and book accommodation packages. Admins then create and send invoices. Server-rendered Twig + Bootstrap. There is no JS build step: vendored assets live in `public/js` and `public/styling`.

## Commands

```shell
composer install
docker compose up -d --wait                       # MySQL 8 + mailcatcher (compose.yaml)
php bin/console doctrine:migrations:migrate
php bin/console doctrine:fixtures:load            # dev only: wipes the DB, then loads src/DataFixtures (admins = app.season_reset.keep_emails / 'testtest', clubs club1-4@example.com / 'password')
symfony serve                                     # or any PHP server with public/ as docroot

php bin/console messenger:consume async -vv       # required for emails to actually be sent (async transport)

php bin/console translation:extract --force --format=yaml --as-tree=9 de
php bin/console translation:extract --force --format=yaml --as-tree=9 en

php bin/console make:migration                    # after changing entities
php bin/phpunit                                   # PHPUnit 12; tests/ has only bootstrap.php, no tests yet
php bin/phpunit --filter SomeTest                 # single test
```

No linter or formatter is configured. Follow `.editorconfig`.

Production runs on shared hosting; `mailerscript.sh` restarts the messenger worker there with PHP at `/usr/local/php8.4/bin/php`.

`composer.json` pins `config.platform.php` to 8.4 so the lock file stays installable on production even when developing on a newer PHP. Keep it in sync with the production PHP version. CSRF deliberately uses session tokens instead of the recipe's stateless mode (see `config/packages/csrf.yaml`); keep that when updating recipes.

## Architecture

- **Domain**: `Registration` is both the club's registration and the security user (login by email; `ROLE_ADMIN` can impersonate via `switch_user`). It owns `Contestant`s, `Official`s and `Invoice`s, and each `Invoice` owns `InvoicePosition`s. All money and quantities are stored as integers ×100 (`*InHundreds` fields).
- **Routing**: all routes are attribute-based and prefixed with `/{_locale}` (`de|en`, default `de`). Access control is a whitelist in `config/packages/security.yaml`, and the catch-all `^/` requires `ROLE_NOBODY`. **Any new route must get an explicit `access_control` entry, or it will be inaccessible.**
- **Limits/deadline**: `AccommodationService` and `ContestantService` compute the remaining capacity from `app.limit.*`. `ContestantRepository` splits contestants into regular vs. late (higher entry fee) by `createdAt` relative to `app.deadline`. Both services are exposed to Twig as globals (`accommodation`, `contestant`).
- **Invoices**: `InvoiceController::new` pre-fills positions (entry fees, ITC packages A–D single/shared, airport transfer) with prices in cents from `app.prices_in_cents`. The quantities come from repository counts. Invoices can be rendered as a PDF (TCPDF) and emailed. Emails use inky/cssinliner Twig templates and go through Messenger (Doctrine transport).
- **Activation**: when `app.is_active` is false, `/welcome` shows the waiting page instead of registration.
- **Translations**: ICU message files `translations/messages+intl-icu.{de,en}.yaml`. Use translation keys in templates rather than literal text.

## Yearly rollover

Each season only needs edits to the parameters in `config/season.yaml` (imported by `config/services.yaml`) (see commits like "update to competition in 2026"): `app.year`, `app.itp_count` and `app.itc_count` (edition numbers, set by hand because some years were cancelled), `app.deadline` (late entry fee applies after it), `app.end_date` (no more changes by clubs after it), `app.prices_in_cents`, and if needed `app.is_active` and `app.limit.*`. The Twig globals reference these parameters.

Then clear last season's data on production with `php bin/console app:season:reset` (back up the database first; `--dry-run` shows what would be deleted). It deletes all contestants, officials, invoices and queued emails, plus every registration except those listed in `app.season_reset.keep_emails`, and resets the ID counters. It aborts if one of the registrations to keep does not exist.
