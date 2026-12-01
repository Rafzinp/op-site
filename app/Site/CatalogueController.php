<?php
namespace Oslo\Site;

use Oslo\Data\ProductQuery;
use Oslo\Data\Products;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;

final class CatalogueController
{
    public static function routes(App $app): void
    {
        $app->router->get('/products.html', self::products(...));
        $app->router->get('/search.html', self::search(...));
        $app->router->get('/product/{slug}', self::product(...));
        $app->router->get('/api/products', self::api(...));
    }

    public static function products(App $app, Request $req): Response
    {
        $query = ProductQuery::fromArray($req->query);
        $repo = new Products($app->db);
        return Site::render($app, 'site/products', ['query' => $query, 'result' => $repo->search($query), 'facets' => $repo->facets()], PageController::meta('/products.html'));
    }

    public static function search(App $app, Request $req): Response
    {
        $query = ProductQuery::fromArray(['q' => $req->query['q'] ?? '']);
        $repo = new Products($app->db);
        return Site::render($app, 'site/search', ['q' => $query->q, 'result' => $repo->search($query), 'facets' => $repo->facets()], PageController::meta('/search.html'));
    }

    public static function product(App $app, Request $req, array $params): Response
    {
        $product = (new Products($app->db))->findPublished($params['slug']);
        if (!$product) {
            return $app->error($req, 404, 'Page not found.');
        }
        return Site::render($app, 'site/product', ['p' => $product], [
            'title' => $product['name'] . ' | oslopack',
            'description' => mb_substr($product['short_description'] ?: $product['name'] . ' from oslopack, supplied by the carton in Qatar.', 0, 160),
            'css' => '/assets/css/pages/product.css',
        ]);
    }

    /** Product facts for the request drawer and the wishlist. */
    public static function api(App $app, Request $req): Response
    {
        $slugs = array_slice(array_filter(explode(',', $req->param('slugs'))), 0, 50);
        $products = array_map(static fn ($p) => [
            'slug' => $p['slug'], 'name' => $p['name'], 'image' => $p['image_path'],
            'price' => $p['price_qar'] === null ? null : (float) $p['price_qar'],
            'sizes' => $p['sizes'], 'options' => $p['options'],
            'packQuantity' => $p['pack_quantity'] === null ? null : (int) $p['pack_quantity'],
        ], array_values((new Products($app->db))->bySlugs($slugs)));
        return Response::json(['products' => $products]);
    }
}
