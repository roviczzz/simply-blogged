<p align="center">
  <img src="public/simply-blogged.webp" width="96" height="96" alt="Simply Blogged Logo" style="border-radius: 16px;">
</p>

<h1 align="center">Simply Blogged</h1>

<p align="center">
  A blog engine built with Laravel 13 and Filament 5.
</p>

---

## Overview

Simply Blogged is a blog application with a public reading interface and a Filament admin panel. Authors write posts in a WYSIWYG rich text editor, upload images that convert to WebP automatically, organize posts with tags, schedule publication dates, and syndicate articles through an RSS feed.

## Features

- Light and dark reading themes styled with Tailwind CSS v4.
- Filament 5 admin panel for posts, tags, and author profile photos.
- Rich text editor with headings (`h1` through `h3`), horizontal dividers, code blocks, lists, tables, and image attachments, plus backwards compatibility for legacy Markdown posts.
- Prism.js syntax highlighting on post pages.
- Automatic WebP conversion on upload for cover images and inline post attachments, plus a `posts:convert-covers-to-webp` Artisan command for bulk conversion.
- RSS feed at `/feed`, Open Graph and Twitter card metadata, canonical URLs, and reading time estimates.

## Tech stack

- [Laravel 13](https://laravel.com/) on PHP 8.3+
- [Filament 5](https://filamentphp.com/)
- Blade components and [Tailwind CSS v4](https://tailwindcss.com/)
- [Vite](https://vitejs.dev/)
- [Prism.js](https://prismjs.com/)
- [PHPUnit](https://phpunit.de/)

## Getting started

### Prerequisites

- PHP 8.3 or newer with SQLite, GD or Imagick, and standard Laravel extensions
- Composer
- Node.js 18+ and npm

### Automated setup

Run the setup script to install dependencies, generate an application key, run migrations, and build assets:

```bash
composer run setup
```

### Manual installation

1. Clone the repository:

```bash
git clone https://github.com/roviczzz/simply-blogged.git
cd simply-blogged
```

2. Install PHP and Node dependencies:

```bash
composer install
npm install
```

3. Configure the environment:

```bash
cp .env.example .env
php artisan key:generate
```

4. Prepare the database and storage:

```bash
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
```

5. Build frontend assets:

```bash
npm run build
```

## Development

Start the PHP server and Vite watcher together:

```bash
composer run dev
```

Open the public blog at `http://localhost:8000` and the admin panel at `http://localhost:8000/admin`.

### Default admin credentials

`AdminUserSeeder` creates a default admin account:

- Email: `admin@example.com` (set `ADMIN_EMAIL` in `.env` to override)
- Password: `password` (set `ADMIN_PASSWORD` in `.env` to override)

Set a strong `ADMIN_PASSWORD` in production.

## Artisan commands

Convert existing cover images to WebP:

```bash
php artisan posts:convert-covers-to-webp --dry-run
php artisan posts:convert-covers-to-webp
```

## Testing and formatting

Run the test suite:

```bash
composer test
```

Format PHP files with Laravel Pint:

```bash
vendor/bin/pint
```

## CI and keep-alive workflows

GitHub Actions workflows live in `.github/workflows/`:

- `ci.yml` runs on pushes and pull requests to `main` or `master`. It checks code style with Pint, builds frontend assets with Node 22, and runs PHPUnit on PHP 8.4 against SQLite.
- `keep-alive-render.yml` runs every 14 minutes and sends a GET request to `${RENDER_URL}/up`.
- `wake-up-supabase.yml` runs daily at 06:00 UTC and probes the Supabase REST and Auth health endpoints.

### Required repository secrets

Configure these secrets in GitHub under Settings, Secrets and variables, Actions:

| Secret | Description | Required | Default |
| --- | --- | --- | --- |
| `RENDER_URL` | Base URL of your Render service | Yes (Render keep-alive) | None |
| `SUPABASE_URL` | Supabase project URL | Yes (single-project probe) | None |
| `SUPABASE_ANON_KEY` | Supabase public anonymous API key | Yes (single-project probe) | None |
| `SUPABASE_TABLE` | Table to query during the REST probe | No | `posts` |
| `SUPABASE_PROJECTS_JSON` | JSON array of Supabase projects for multi-project probing | No | None |

## Changelog

See [docs/CHANGELOG.md](docs/CHANGELOG.md).

## License

This project is licensed under the [MIT License](LICENSE).
