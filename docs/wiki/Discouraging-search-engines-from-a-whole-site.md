A site that is not ready for search, such as one still being built or a copy used for review, can ask search engines to stay away from every page, PDF and image at once. The setting is a toggle on a global set, *Discourage search engines from indexing this site*, and each site has its own.

## What it produces

While the toggle is on for a site, every page on that site carries:

```html
<meta name="robots" content="noindex, nofollow">
```

This replaces whatever the page's own [robots directives](Setting-robots-directives-on-an-entry.md) say: a page with *nosnippet* on still carries only `noindex, nofollow`. Turning the toggle off restores each page's own directives.

## Which site it applies to

The toggle is read for the site the page belongs to, so turning it on for one site leaves the others alone. A site that has not set the toggle itself takes the value of the site its global values are localized from.

## Where it is stored

By default the toggle is the `discourage_indexing` field on the `uams_multisite_settings` global set. An administrator can point the add-on at another global set and field with [`robots.meta_global` and `robots.meta_discourage_field`](Configuration.md#robots), or set either to `null` to switch the setting off entirely. The Control Panel form for that global set belongs to the host site, not to the add-on.

## PDFs, images and other files

A file has no page to hold the tag, so it is covered by an `X-Robots-Tag: noindex, nofollow` response header. The web server sends the files, so it needs [a rule](#web-server-rule); without the rule, only the pages and the resized images the application sends are covered.

| The file | Covered while |
| --- | --- |
| In a site's own folder: a folder named after the site's handle, directly inside one of [`robots.files.site_folders`](Configuration.md#robots) | That site has the toggle on |
| Anywhere else, so possibly used by several sites | Every site has the toggle on |

`site_folders` is empty until you set it. Its paths start at the application's own URL, so an application installed in a subdirectory leaves that subdirectory out here, and puts it in the web server rule. With asset folders laid out as `assets/files/<site handle>/`, it is:

```php
'files' => [
    'site_folders' => ['assets/files', 'assets/images'],
    'marker_path' => null,
],
```

A resized image that the application sends gets the header from the add-on, by the same table. A resized image written to a public folder is sent by the web server, so it needs that folder in the rule and, to follow one site, in `site_folders`: with Glide's cache in `public/img`, the entry for the `images` container is `img/containers/images`.

### Marker files

The add-on keeps one empty file for each site with the toggle on, named after the site's handle, in `storage/aether-seo/noindex` (change it with `robots.files.marker_path`). While every site has the toggle on there is one more, `all.sites`. The web server must be able to read the directory, and it must stay outside the web root. Give `marker_path` a directory of its own.

The markers are updated when the global set or a site is saved in the Control Panel or by code. Rebuild them from the stored settings after a deployment, after the settings arrive with a content change (a `git pull`, for example), after changing `marker_path`, and after a restore:

```bash
php please seo:noindex-markers
```

If a marker cannot be written when a setting is saved, the setting is still saved, the editor is told, and a warning naming the file is logged.

## Web server rule

Change the folder names to match `site_folders`, and the paths to the site's own. Test it with `curl -I` on a PDF and an image, with the toggle on and off.

### nginx

Place both blocks, in this order, above any other `location` that matches these files by extension, because nginx uses the first matching regular expression.

```nginx
# A folder named after a site.
location ~ ^/assets/(?:files|images)/(?<seo_site>[A-Za-z0-9_-]+)/ {
    set $seo_robots "";
    if (-f /var/www/site/storage/aether-seo/noindex/$seo_site) { set $seo_robots "noindex, nofollow"; }
    if (-f /var/www/site/storage/aether-seo/noindex/all.sites) { set $seo_robots "noindex, nofollow"; }
    add_header X-Robots-Tag $seo_robots;
}

# Every other asset folder is shared.
location ~ ^/assets/ {
    set $seo_robots "";
    if (-f /var/www/site/storage/aether-seo/noindex/all.sites) { set $seo_robots "noindex, nofollow"; }
    add_header X-Robots-Tag $seo_robots;
}
```

An `add_header` in a `location` replaces every `add_header` set outside it, so repeat in both blocks any header the server sets for these files, such as `Strict-Transport-Security`.

### Apache

This rule needs `mod_rewrite` and `mod_headers`, and goes in the virtual host, or in `public/.htaccess` above the rules that send requests to `index.php`. It has not been tried on a server.

```apache
RewriteEngine On

RewriteCond %{REQUEST_URI} ^/assets/(?:files|images)/([A-Za-z0-9_-]+)/
RewriteCond /var/www/site/storage/aether-seo/noindex/%1 -f
RewriteRule ^ - [E=SEO_NOINDEX:1]

RewriteCond %{REQUEST_URI} ^/assets/
RewriteCond /var/www/site/storage/aether-seo/noindex/all.sites -f
RewriteRule ^ - [E=SEO_NOINDEX:1]

Header set X-Robots-Tag "noindex, nofollow" env=SEO_NOINDEX
```

## Turning it off

Turn the toggle off for the site and save. The pages drop the tag and the marker is removed, so the files lose the header. A search engine that has already dropped a page or a file lists it again only after it next reads it.

## What it does not change

The setting asks search engines not to index the site; it does not stop anyone visiting it or downloading a file, and it does not change `robots.txt` or the sitemaps. A search engine that has already indexed a page or a file drops it only after it next reads it and sees the tag or the header.
