<?php
namespace Oslo\Site;

use Oslo\Db;
use Oslo\Http\App;
use PDO;

/** Search and social tags for a public page: titles and descriptions (with admin overrides), canonical address, robots, Open Graph and structured data. */
final class Seo
{
    /** Pages that should not appear in search results. */
    public const NOINDEX = ['/search.html', '/thank-you.html', '/wishlist.html'];
    public const SUFFIX = ' | oslopack';

    /** @return array{title: string, description: string} */
    public static function productDefaults(array $p): array
    {
        return [
            'title' => $p['name'] . self::SUFFIX,
            'description' => mb_substr($p['short_description'] ?: $p['name'] . ' from oslopack, supplied by the carton in Qatar.', 0, 160),
        ];
    }

    public static function pages(): array
    {
        static $pages;
        return $pages ??= require dirname(__DIR__, 2) . '/templates/site/pages.php';
    }

    /** @return array<string, array{title: string, description: string, image: string, noindex: bool}> admin overrides keyed by path */
    public static function overrides(PDO $db): array
    {
        $rows = [];
        foreach ($db->query('SELECT path, title, description, image, noindex, schema_mode, schema_custom FROM seo_meta')->fetchAll() as $r) {
            $rows[$r['path']] = ['title' => $r['title'], 'description' => $r['description'], 'image' => $r['image'], 'noindex' => (bool) $r['noindex'], 'schema_mode' => $r['schema_mode'], 'schema_custom' => (string) $r['schema_custom']];
        }
        return $rows;
    }

    /** Every page the admin can edit: path => label, kind and the title and description the site uses without an override. */
    public static function entries(PDO $db): array
    {
        $entries = [];
        foreach (self::pages() as $path => $page) {
            $entries[$path] = ['kind' => 'Page', 'label' => $path === '/index.html' ? 'Home' : self::plain($page['title']), 'title' => $page['title'], 'description' => $page['description'], 'noindex' => in_array($path, self::NOINDEX, true)];
        }
        foreach ((new \Oslo\Data\SitePages($db))->published() as $page) {
            $entries["/{$page['slug']}.html"] = ['kind' => 'Page', 'label' => $page['title'], 'title' => $page['title'] . self::SUFFIX, 'description' => Content::excerpt($page['content']), 'noindex' => false];
        }
        foreach ($db->query('SELECT slug, name, short_description FROM products WHERE published = 1 AND deleted_at IS NULL ORDER BY name')->fetchAll() as $p) {
            $d = self::productDefaults($p);
            $entries['/product/' . $p['slug']] = ['kind' => 'Product', 'label' => $p['name']] + $d + ['noindex' => false];
        }
        return $entries;
    }

    /** Removes a page's override row once nothing in it differs from the defaults. */
    public static function tidy(PDO $db, string $path): void
    {
        Db::run($db, "DELETE FROM seo_meta WHERE path = ? AND title = '' AND description = '' AND image = '' AND noindex = 0 AND schema_mode = 'auto' AND schema_custom IS NULL", [$path]);
    }

    /**
     * The search-readiness checklist for a page. $extra adds checks that only some pages have (products).
     * @param list<array{0: string, 1: bool}> $extra
     * @return list<array{0: string, 1: bool}> label and whether it passes
     */
    public static function checks(string $title, string $description, bool $hasImage, bool $indexable, array $extra = []): array
    {
        $t = mb_strlen(self::plain($title) === $title ? $title : $title);
        $d = mb_strlen($description);
        $mentions = (bool) preg_match('/\b(qatar|doha)\b/i', $title . ' ' . $description);
        return array_merge([
            ["Search title 30 to 60 characters (now $t)", $t >= 30 && $t <= 60],
            ["Search description 120 to 160 characters (now $d)", $d >= 120 && $d <= 160],
            ['Mentions Qatar or Doha in the title or description', $mentions],
            ['Link-preview image available', $hasImage],
            ['Search engines are allowed to show this page', $indexable],
        ], $extra);
    }

    /** The address search engines should treat as the page's own. */
    public static function canonicalPath(string $path): string
    {
        return $path === '/index.html' ? '/' : $path;
    }

    public static function plain(string $title): string
    {
        return str_ends_with($title, self::SUFFIX) ? substr($title, 0, -strlen(self::SUFFIX)) : $title;
    }

    /** The address visitors reach the site at: the live address saved in the admin, else the server setting. */
    public static function base(App $app, array $s = []): string
    {
        $live = $s['seo.live_url'] ?? '';
        return $live !== '' ? rtrim($live, '/') : rtrim((string) $app->config->get('app.url'), '/');
    }

    public static function url(App $app, array $s, string $path): string
    {
        return self::base($app, $s) . $path;
    }

    public static function absolute(App $app, string $url, array $s = []): string
    {
        return preg_match('#^https?://#', $url) ? $url : self::url($app, $s, $url);
    }

    /** Adds title, description, canonical, robots, social and structured-data values to a page's meta. */
    public static function apply(App $app, array $meta, array $s): array
    {
        if (!isset($meta['path'])) {
            return $meta;
        }
        $path = $meta['path'];
        $o = Db::run($app->db, 'SELECT title, description, image, noindex, schema_mode, schema_custom FROM seo_meta WHERE path = ?', [$path])->fetch() ?: ['title' => '', 'description' => '', 'image' => '', 'noindex' => 0, 'schema_mode' => 'auto', 'schema_custom' => null];
        $title = $o['title'] !== '' ? $o['title'] : $meta['title'];
        $description = $o['description'] !== '' ? $o['description'] : (($meta['description'] ?? '') !== '' ? $meta['description'] : ($s['site.description'] ?? ''));
        $name = ($s['site.name'] ?? '') !== '' ? $s['site.name'] : 'oslopack';
        $hidden = ($s['seo.hide_site'] ?? '0') === '1';
        $canonical = self::url($app, $s, self::canonicalPath($path));
        $image = self::absolute($app, $o['image'] !== '' ? $o['image'] : (($meta['image'] ?? '') !== '' ? $meta['image'] : ($s['seo.default_image'] ?? '')), $s);
        $noindex = (bool) $o['noindex'] || in_array($path, self::NOINDEX, true) || !empty($meta['force_noindex']);

        return array_merge($meta, [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => $hidden ? 'noindex,nofollow' : ($noindex ? 'noindex,follow' : ''),
            'og' => [
                'og:site_name' => $name, 'og:locale' => 'en_QA', 'og:type' => $meta['og_type'] ?? 'website',
                'og:title' => $title, 'og:description' => $description, 'og:url' => $canonical, 'og:image' => $image,
                'twitter:card' => 'summary_large_image', 'twitter:title' => $title, 'twitter:description' => $description, 'twitter:image' => $image,
            ],
            'jsonld' => match ($o['schema_mode']) {
                'off' => [],
                'custom' => self::parseCustom((string) $o['schema_custom'])[0] ?? [],
                default => self::structured($app, $meta, $s, $title, $description, $image, $canonical),
            },
            'ga4' => $s['seo.ga4_id'] ?? '',
            'gsc' => $s['seo.gsc_verification'] ?? '',
            'bing' => $s['seo.bing_verification'] ?? '',
            'gtm' => $s['seo.gtm_id'] ?? '', 'clarity' => $s['seo.clarity_id'] ?? '', 'pixel' => $s['seo.pixel_id'] ?? '',
        ]);
    }

    /** @return list<array<string,mixed>> */
    private static function structured(App $app, array $meta, array $s, string $title, string $description, string $image, string $canonical): array
    {
        $data = [];
        $home = self::url($app, $s, '/');
        $siteName = ($s['site.name'] ?? '') !== '' ? $s['site.name'] : 'oslopack';
        $on = static fn (string $type): bool => ($s["schema.$type"] ?? '1') !== '0';
        if (($meta['path'] ?? '') === '/index.html') {
            if ($on('organization')) {
                $org = [
                    '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $siteName, 'url' => $home,
                    'logo' => self::absolute($app, ($s['schema.logo'] ?? '') !== '' ? $s['schema.logo'] : '/assets/img/oslopack-logo.svg', $s),
                    'email' => $s['contact.email'] ?? '', 'telephone' => $s['contact.phone_1'] ?? '',
                    'address' => ['@type' => 'PostalAddress', 'streetAddress' => $s['contact.address'] ?? '', 'addressLocality' => 'Doha', 'addressCountry' => 'QA'],
                ];
                if (($s['schema.legal_name'] ?? '') !== '') {
                    $org['legalName'] = $s['schema.legal_name'];
                }
                if (($s['schema.founded'] ?? '') !== '') {
                    $org['foundingDate'] = $s['schema.founded'];
                }
                $links = array_values(array_unique(array_filter(array_map('trim', array_merge([$s['social.instagram'] ?? '', $s['social.linkedin'] ?? '', $s['social.facebook'] ?? ''], explode("\n", $s['schema.profiles'] ?? ''))))));
                if ($links) {
                    $org['sameAs'] = $links;
                }
                $data[] = $org;
            }
            if ($on('website')) {
                $data[] = [
                    '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $siteName, 'url' => $home,
                    'potentialAction' => ['@type' => 'SearchAction', 'target' => self::url($app, $s, '/search.html?q={search_term_string}'), 'query-input' => 'required name=search_term_string'],
                ];
            }
        } elseif ($on('breadcrumbs')) {
            $crumbs = $meta['crumbs'] ?? [[self::plain($meta['title']), $meta['path']]];
            $items = [['name' => 'Home', 'path' => '/']];
            foreach ($crumbs as [$name, $to]) {
                $items[] = ['name' => $name, 'path' => $to];
            }
            $data[] = [
                '@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(static fn (array $i, int $n): array => ['@type' => 'ListItem', 'position' => $n + 1, 'name' => $i['name'], 'item' => self::url($app, $s, $i['path'])], $items, array_keys($items)),
            ];
        }
        if (isset($meta['product']) && $on('product')) {
            $p = $meta['product'];
            $product = [
                '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'description' => $description, 'url' => $canonical,
                'image' => [$image], 'brand' => ['@type' => 'Brand', 'name' => ($p['brand'] ?? '') !== '' ? $p['brand'] : $siteName],
            ];
            if (!empty($p['sku'])) {
                $product['sku'] = $p['sku'];
            }
            if (!empty($p['category_name'])) {
                $product['category'] = $p['category_name'];
            }
            if ($p['price_qar'] !== null && $p['price_qar'] !== '') {
                $product['offers'] = ['@type' => 'Offer', 'url' => $canonical, 'priceCurrency' => 'QAR', 'price' => number_format((float) $p['price_qar'], 2, '.', ''), 'availability' => 'https://schema.org/InStock'];
            }
            $data[] = $product;
            if ($on('faq') && !empty($p['faqs'])) {
                $data[] = [
                    '@context' => 'https://schema.org', '@type' => 'FAQPage',
                    'mainEntity' => array_map(static fn (array $f): array => ['@type' => 'Question', 'name' => $f['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']]], $p['faqs']),
                ];
            }
        }
        return $data;
    }

    /** Everything a product page passes to the layout besides its template data. */
    public static function productMeta(array $product): array
    {
        $crumbs = [['Shop', '/products.html']];
        if ($product['category_name']) {
            $crumbs[] = [$product['category_name'], '/products.html?category=' . rawurlencode($product['category_slug'])];
        }
        $crumbs[] = [$product['name'], '/product/' . $product['slug']];
        return self::productDefaults($product) + [
            'css' => '/assets/css/pages/product.css',
            'path' => '/product/' . $product['slug'], 'og_type' => 'product', 'image' => $product['image_path'],
            'product' => $product, 'crumbs' => $crumbs,
        ];
    }

    /** The structured data the site would write for a path with no override. Null when the path is not a page or published product. */
    public static function automatic(App $app, string $path): ?array
    {
        $s = (new \Oslo\Data\Settings($app->db))->all();
        if (str_starts_with($path, '/product/')) {
            $product = (new \Oslo\Data\Products($app->db))->findPublished(substr($path, 9));
            $meta = $product ? self::productMeta($product) : null;
        } else {
            $meta = isset(self::pages()[$path]) ? PageController::meta($path) : null;
        }
        if ($meta === null) {
            return null;
        }
        $image = self::absolute($app, ($meta['image'] ?? '') !== '' ? $meta['image'] : ($s['seo.default_image'] ?? ''), $s);
        return self::structured($app, $meta, $s, $meta['title'], $meta['description'] ?? '', $image, self::url($app, $s, self::canonicalPath($path)));
    }

    /** @return array{0: ?list<array<string,mixed>>, 1: ?string} the blocks, or null and a message in plain words */
    public static function parseCustom(string $json): array
    {
        if (trim($json) === '') {
            return [null, 'Paste your JSON-LD here.'];
        }
        if (strlen($json) > 20000) {
            return [null, 'Use 20,000 characters or fewer.'];
        }
        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [null, 'That is not valid JSON.'];
        }
        $blocks = is_array($data) && array_is_list($data) ? $data : [$data];
        if (!$blocks) {
            return [null, 'Add at least one object with an "@type".'];
        }
        foreach ($blocks as &$block) {
            if (!is_array($block) || array_is_list($block) || !isset($block['@type']) || !(is_string($block['@type']) || is_array($block['@type']))) {
                return [null, 'Every object needs an "@type", for example "LocalBusiness".'];
            }
            $block = ['@context' => 'https://schema.org'] + $block;
        }
        return [$blocks, null];
    }

    /** JSON safe to place inside a script block. */
    public static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
    }
}
