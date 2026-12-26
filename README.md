# Pure Blog

Pure Blog is a simple, flat-file blogging platform with a Markdown-first editor and a lightweight admin area. It stores posts and pages as Markdown files on disk—no database required.

This repository is **v3.9.7** of [Pure Blog](https://github.com/kevquirk/pureblog), plus extra hardening and features for personal use.

## Features

- Flat-file Markdown posts and pages with front matter
- Admin dashboard, content manager, image library, and draft previews
- Tags, search, pagination, RSS, sitemap, and scheduled posts
- Reading time, feature images, dynamic Open Graph cards, and custom navigation
- Themes with a theme creator, custom CSS, hooks, and optional comments integration
- Image thumbnails, galleries, and site backup download
- Two-factor authentication (TOTP) with backup codes
- JSON REST API at `/api`, disabled until you generate a token in Settings → User
- Optional automatic updates (off by default) with backup pruning
- Configurable admin URL path. Direct `/admin/` access returns 404 until you enter through the custom path
- Built-in updater pointed at [Banezzz/pureblog](https://github.com/Banezzz/pureblog) releases, with version compare that will not offer a downgrade
- Complete Simplified Chinese (`zh_CN`) language pack
- Automatic table of contents on long posts
- Related posts by shared tags
- Year archives at `/archive` and `/archive/YYYY`
- JSON-LD structured data and Twitter card meta tags
- Extra `.htaccess` hardening (config/backup/git/VERSION, hidden files)
- MIME-forced image extensions and CSRF protection on the setup form

## Requirements

- PHP 8.1 or newer
- A standard web server (Apache or Nginx)
- Required PHP extensions: `mbstring`, `xml`
- Recommended PHP extensions: `curl`, `zip`, `gd` or `imagick` (thumbnails)
- Write access to `/config`, `/content`, `/data`, `/cache`, and `/backup`

## Getting started

1. Download the Pure Blog package.
2. Extract the zip file and upload the contents to your web server.
3. Visit the URL of your blog and setup will automatically start.
4. Once your site is set up, visit `/admin` and log in. You can later change the admin path in Settings → User.

## Content

Posts live in `content/posts` and pages live in `content/pages`. Uploaded images are stored in `/content/images/[post/page-slug]`.

## Notes

- Pure Blog is intentionally minimal and designed for personal sites.
- HTML in Markdown is supported.
- Table of contents, related posts, and JSON-LD can be toggled in Settings → Site.

## Upgrading from v3.7.x

The in-app updater handles this upgrade. It keeps your existing `.htaccess` files, so if you use the REST API behind PHP-FPM or CGI, add this line to the root `.htaccess`, below `RewriteEngine On`:

```apache
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

Saving a post or page now normalises its slug. A slug containing other punctuation (for example `.`) changes the next time you save it, and so does its URL.

## Releasing

Sites update from this repository's GitHub releases. Set `VERSION` on `main`, then push an annotated tag named `v<version>-custom`; the suffix is ignored when versions are compared. The tag message becomes the release notes:

```bash
git tag -a v3.9.8-custom --cleanup=verbatim -F notes.md origin/main
git push origin v3.9.8-custom
```

`--cleanup=verbatim` keeps Markdown headings, which git would otherwise strip as comments. A version such as `v3.10.0-beta.1-custom` is published as a pre-release for the beta channel.

## Upgrading from v2.x to v3.x

v3 restructured the core and cannot be applied with the old in-app updater. Treat this as a manual upgrade.

The full production playbook — written so a coding agent can run the upgrade on a live server — is **[docs/upgrade-v2-to-v3.md](docs/upgrade-v2-to-v3.md)**. Use that document, not the in-app updater, for the jump to `v3.7.2-custom`.

Short version:

- Do **not** overwrite `config/`, `content/posts/`, `content/pages/`, `content/images/`, `content/css/`, `data/`, or `backup/`.
- Keep any custom rules you added to the root `.htaccess`.
- Delete leftover v2 files: `admin/pages.php`, `admin/delete-post.php`, `admin/delete-page.php`, `config/hooks-example.php`.
- Log in again. Remember-me cookies from v2.x are invalid.
- If search looks empty, rebuild the index: `php -r "require 'functions.php'; build_search_index(); echo 'done';"`
- Review Settings → Site (reading time, table of contents, related posts, JSON-LD).
- If you use a custom admin path, enter through that path after the upgrade.
