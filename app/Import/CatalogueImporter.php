<?php
namespace Oslo\Import;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Oslo\Data\Categories;
use Oslo\Data\Products;
use Oslo\Data\Slug;
use Oslo\Db;
use Oslo\Uploads\ImageStore;
use PDO;

/** Reads the products and categories shown on the old static pages. */
final class CatalogueImporter
{
    /** page => order matters: the first page that shows a product supplies its image */
    private const PAGES = ['products.html', 'index.html', 'category-eco-bagasse.html', 'wishlist.html', 'search.html', 'product.html',
        'industries/cafes.html', 'industries/restaurants.html', 'industries/hotels.html', 'blog-article.html'];

    public function __construct(private PDO $db, private ImageStore $images) {}

    private static function load(string $file): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . file_get_contents($file));
        return new DOMXPath($dom);
    }

    private static function text(?\DOMNode $node): string
    {
        return $node ? trim(preg_replace('/\s+/u', ' ', $node->textContent)) : '';
    }

    private static function cls(string $name): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' $name ')";
    }

    /** @return array{products: array, categories: array, conflicts: array<string, array<int, ?float>>} */
    public function scan(string $root): array
    {
        $products = $prices = [];
        foreach (self::PAGES as $page) {
            $xp = self::load("$root/$page");
            $base = dirname($page) === '.' ? '' : dirname($page) . '/';
            foreach ($xp->query('//h4') as $heading) {
                // the card is the closest ancestor that shows a price and holds only this heading
                for ($card = $heading->parentNode; $card instanceof DOMElement; $card = $card->parentNode) {
                    if ($xp->query('.//h4', $card)->length > 1) {
                        continue 2;
                    }
                    if (preg_match('/QAR\s*[\d,]+|Price on request/', self::text($card)) && $xp->query('.//img', $card)->length) {
                        break;
                    }
                }
                if (!$card instanceof DOMElement) {
                    continue;
                }
                $name = self::text($heading);
                $slug = Slug::from($name);
                preg_match('/QAR\s*([\d,]+)|Price on request/', self::text($card), $m);
                $price = isset($m[1]) && $m[1] !== '' ? (float) str_replace(',', '', $m[1]) : null;
                $prices[$slug][$price === null ? 'request' : (string) $price] = $price;

                $img = $xp->query('.//img', $card)->item(0);
                $sizes = array_map(self::text(...), iterator_to_array($xp->query('.//*[' . self::cls('vr') . ']/span', $card)));
                $badge = self::text($xp->query('.//span[' . self::cls('bg') . ']', $card)->item(0));
                $products[$slug] ??= ['slug' => $slug, 'name' => $name, 'image' => null, 'sizes' => [], 'badge' => null, 'category' => null,
                    'sku' => null, 'short_description' => '', 'pack_quantity' => null, 'options' => [], 'specs' => [], 'related' => []];
                $products[$slug]['image'] ??= $img ? $root . '/' . self::resolve($base . $img->getAttribute('src')) : null;
                $products[$slug]['sizes'] = $products[$slug]['sizes'] ?: array_values(array_filter($sizes));
                $products[$slug]['badge'] ??= $badge ?: null;
                if ($page === 'category-eco-bagasse.html' && $xp->query('.//button', $card)->length) {
                    $products[$slug]['category'] = 'Eco bagasse';
                }
            }
        }
        $this->detail($root, $products);

        $conflicts = [];
        foreach ($prices as $slug => $seen) {
            if (count($seen) > 1) {
                $list = array_values($seen);
                usort($list, static fn ($a, $b) => ($a === null ? -1 : $a) <=> ($b === null ? -1 : $b));
                $conflicts[$slug] = $list;
            }
        }
        foreach ($products as $slug => &$product) {
            $product['price'] = isset($conflicts[$slug]) ? null : array_values($prices[$slug])[0];
        }
        unset($product);

        $categories = [];
        $xp = self::load("$root/index.html");
        foreach ($xp->query('//div[' . self::cls('cg') . ']/a') as $sort => $link) {
            $categories[] = ['name' => self::text($xp->query('./span', $link)->item(0)), 'sort' => $sort,
                'image' => $root . '/' . $xp->query('.//img', $link)->item(0)->getAttribute('src')];
        }
        return ['products' => $products, 'categories' => $categories, 'conflicts' => $conflicts];
    }

    private static function resolve(string $path): string
    {
        return preg_replace('#[^/]+/\.\./#', '', $path);
    }

    /** product.html describes one product in full. */
    private function detail(string $root, array &$products): void
    {
        $xp = self::load("$root/product.html");
        $name = self::text($xp->query('//h1')->item(0));
        $slug = Slug::from($name);
        if (!isset($products[$slug])) {
            return;
        }
        $page = self::text($xp->query('//body')->item(0));
        $p = &$products[$slug];
        $p['category'] = 'Paper cups';
        preg_match('/SKU\s+([A-Z0-9-]+)/', $page, $m);
        $p['sku'] = $m[1] ?? null;
        preg_match('/carton of ([\d,]+)/', $page, $m);
        $p['pack_quantity'] = isset($m[1]) ? (int) str_replace(',', '', $m[1]) : null;
        preg_match('/(A ripple wall keeps.*?maroon\.)/u', $page, $m);
        $p['short_description'] = $m[1] ?? '';
        // the "Lid" choice buttons
        foreach ($xp->query('//button') as $button) {
            $label = self::text($button);
            if (preg_match('/^(No lid|Black lid|Brown sleeve)$/', $label)) {
                $p['options'][] = $label;
            }
        }
        foreach (['Capacity', 'Material', 'Colours', 'Pack size', 'Matching lids', 'Lead time'] as $label) {
            $node = $xp->query("//*[not(*) and normalize-space(text())='$label']")->item(0);
            for ($next = $node?->nextSibling; $next && !$next instanceof DOMElement; $next = $next->nextSibling);
            if (!empty($next)) {
                $p['specs'][] = [$label, self::text($next)];
            }
        }
        $after = false;
        foreach ($xp->query('//h2|//h4') as $node) {
            if ($node->nodeName === 'h2') {
                $after = self::text($node) === 'You may also need';
            } elseif ($after) {
                $p['related'][] = Slug::from(self::text($node));
            }
        }
    }

    private function image(?string $source, string $folder): string
    {
        return $source && is_file($source)
            ? $this->images->store(['tmp_name' => $source, 'error' => UPLOAD_ERR_OK], $folder)
            : '';
    }

    /**
     * Adds what is missing and never overwrites an admin's edits.
     * @param array<string, int|float|null> $priceChoices slug => chosen price (null = on request)
     * @return array{imported: int, hidden: string[]}
     */
    public function import(array $scan, array $priceChoices): array
    {
        $categories = new Categories($this->db);
        $repo = new Products($this->db);
        $categoryIds = [];
        foreach ($categories->all() as $row) {
            $categoryIds[$row['name']] = (int) $row['id'];
        }
        foreach ($scan['categories'] as $category) {
            $categoryIds[$category['name']] ??= $categories->save(null,
                ['name' => $category['name'], 'sort' => $category['sort'], 'image_path' => $this->image($category['image'], 'categories')]);
        }

        $imported = 0;
        $hidden = $ids = $new = [];
        // reversed, so that "latest first" keeps the order of the old Products page
        foreach (array_reverse($scan['products'], true) as $slug => $p) {
            $conflict = isset($scan['conflicts'][$slug]);
            $chosen = array_key_exists($slug, $priceChoices);
            $price = $conflict ? ($chosen ? $priceChoices[$slug] : null) : $p['price'];
            $existing = Db::run($this->db, 'SELECT id, published, price_qar FROM products WHERE slug = ?', [$slug])->fetch();
            if ($existing) {
                $ids[$slug] = (int) $existing['id'];
                // a choice made after the first run
                if ($conflict && $chosen && !$existing['published'] && $existing['price_qar'] === null) {
                    Db::run($this->db, 'UPDATE products SET price_qar = ?, published = 1 WHERE id = ?', [$price, $existing['id']]);
                } elseif ($conflict && !$chosen && !$existing['published']) {
                    $hidden[] = $slug;
                }
                continue;
            }
            $publish = !$conflict || $chosen;
            if (!$publish) {
                $hidden[] = $slug;
            }
            $new[$slug] = [
                'slug' => $slug, 'name' => $p['name'], 'sku' => $p['sku'], 'material_id' => null,
                'category_id' => $p['category'] ? ($categoryIds[$p['category']] ?? null) : null,
                'short_description' => $p['short_description'], 'price_qar' => $price, 'pack_quantity' => $p['pack_quantity'],
                'badge' => $p['badge'], 'image_path' => $this->image($p['image'], 'products'), 'published' => (int) $publish,
                'sizes' => $p['sizes'], 'options' => $p['options'], 'specs' => $p['specs'], 'related' => [], 'types' => [],
            ];
            $ids[$slug] = $repo->save(null, $new[$slug]);
            $imported++;
        }
        // related products can only be linked once every product exists
        foreach ($new as $slug => $data) {
            $related = array_values(array_filter(array_map(static fn ($s) => $ids[$s] ?? null, $scan['products'][$slug]['related'])));
            if ($related) {
                $repo->save($ids[$slug], ['related' => $related] + $data);
            }
        }
        return ['imported' => $imported, 'hidden' => $hidden];
    }
}
