<?php
namespace Oslo\Service;

use Oslo\Data\Products;
use Oslo\Data\Quotes;
use Oslo\Data\Settings;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Mail\Message;
use Oslo\Mail\Outbox;
use Oslo\Security\FormGuard;
use Oslo\Security\RateLimiter;
use Oslo\Uploads\ArtworkStore;
use Oslo\Uploads\UploadError;

final class QuoteService
{
    private const MAX_ITEMS = 50;
    private const MAX_QUANTITY = 10000;

    public function __construct(private App $app) {}

    private static function fail(array $errors, int $status = 422, array $removed = []): Response
    {
        return Response::json(['errors' => $errors] + ($removed ? ['removed' => $removed] : []), $status);
    }

    private static function created(string $reference): Response
    {
        return Response::json(['reference' => $reference], 201);
    }

    public function submit(Request $req): Response
    {
        $key = strtolower($req->input('submission_key'));
        $source = $req->input('source');
        if (!in_array($source, ['form', 'drawer'], true) || !FormGuard::validKey($key)) {
            return self::fail(['form' => 'Reload the page and try again.']);
        }
        $quotes = new Quotes($this->app->db);
        // a retry of something already stored: same answer, nothing new
        if ($reference = $quotes->referenceFor($key)) {
            return self::created($reference);
        }
        if (!FormGuard::passes($this->app->config, $req)) {
            return self::fail(['form' => 'We could not accept that. Wait a few seconds and send again.']);
        }

        $field = static fn (string $k, int $max): string => mb_substr(mb_scrub($req->input($k)), 0, $max + 1);
        $in = ['name' => $field('name', 80), 'company' => $field('company', 120), 'email' => $field('email', 190), 'phone' => $field('phone', 30),
            'area' => $field('area', 120), 'needed_by' => $req->input('needed_by'), 'note' => $field('note', 2000), 'lpo' => $field('lpo', 40)];
        $errors = [];
        if ($in['name'] === '' || mb_strlen($in['name']) > 80) {
            $errors['name'] = 'Enter your name (up to 80 characters).';
        }
        if (!preg_match('/^\d{8}$/', preg_replace(['/[\s\-()]/', '/^(\+|00)?974(?=\d{8}$)/'], '', $in['phone']))) {
            $errors['phone'] = 'Enter an 8-digit Qatar number.';
        }
        if (($source === 'form' && $in['email'] === '') || ($in['email'] !== '' && (strlen($in['email']) > 190 || !filter_var($in['email'], FILTER_VALIDATE_EMAIL)))) {
            $errors['email'] = 'Enter a valid email address.';
        }
        foreach (['company' => 120, 'area' => 120, 'note' => 2000, 'lpo' => 40] as $name => $max) {
            if (mb_strlen($in[$name]) > $max) {
                $errors[$name] = "Use $max characters or fewer.";
            }
        }
        $date = null;
        if ($in['needed_by'] !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $in['needed_by']);
            if (!$date || $date->format('Y-m-d') !== $in['needed_by']) {
                $errors['needed_by'] = 'Choose a real date.';
            }
        }

        $lines = json_decode($req->input('items') ?: '[]', true);
        $removed = $items = [];
        if (!is_array($lines) || !array_is_list($lines) || count($lines) > self::MAX_ITEMS) {
            $errors['items'] = 'Your request list could not be read, or it has more than 50 lines.';
        } else {
            $products = new Products($this->app->db);
            $found = $products->bySlugs(array_map(static fn ($l) => is_array($l) && is_string($l['slug'] ?? null) ? $l['slug'] : '', $lines));
            foreach ($lines as $line) {
                $slug = is_array($line) && is_string($line['slug'] ?? null) ? mb_substr(mb_scrub($line['slug']), 0, 80) : '';
                $quantity = $line['quantity'] ?? null;
                if (!is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
                    $errors['items'] = 'Each quantity must be between 1 and 10,000 cartons.';
                    break;
                }
                if (!isset($found[$slug])) {
                    $known = \Oslo\Db::run($this->app->db, 'SELECT name FROM products WHERE slug = ?', [$slug])->fetchColumn();
                    $removed[] = ['slug' => $slug, 'name' => $known ?: $slug];
                    continue;
                }
                $product = $found[$slug];
                $choice = static fn (string $k, array $allowed): string => in_array($line[$k] ?? null, $allowed, true) ? $line[$k] : '';
                $items[] = ['product_id' => $product['id'], 'name' => $product['name'], 'quantity' => $quantity, 'unit_price' => $product['price_qar'],
                    'size' => $choice('size', $product['sizes']), 'option' => $choice('option', $product['options'])];
            }
            if (!isset($errors['items']) && !$lines && $in['note'] === '') {
                $errors['items'] = 'Add at least one product, or tell us what you need in the note.';
            }
        }
        if ($removed) {
            $errors['items'] = 'Some products are no longer available. We removed them from your list; check it and send again.';
        }

        $file = $req->files['artwork'] ?? null;
        $hasFile = $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $artworkStore = new ArtworkStore($this->app->config->get('app.storage'));
        $artwork = null;
        if ($hasFile && !$errors) {
            try {
                $artwork = $artworkStore->store($file);
            } catch (UploadError $e) {
                $errors['artwork'] = $e->getMessage();
            }
        }
        if ($errors) {
            return self::fail($errors, 422, $removed);
        }
        if (!(new RateLimiter($this->app->db))->hit('quote', $req->ip(), 5, 600)) {
            $artworkStore->delete($artwork['path'] ?? null);
            return self::fail(['form' => 'Too many requests. Wait ten minutes, or message us on WhatsApp.'], 429);
        }

        $estimate = array_sum(array_map(static fn ($i) => (float) $i['unit_price'] * $i['quantity'], $items));
        $row = [
            'submission_key' => $key, 'source' => $source, 'name' => $in['name'], 'company' => $in['company'], 'email' => $in['email'] ?: null,
            'phone' => $in['phone'], 'area' => $in['area'], 'needed_by' => $date?->format('Y-m-d'), 'note' => $in['note'], 'lpo' => $in['lpo'],
            'custom_printing' => $req->input('custom_printing') === '1' ? 1 : 0, 'estimate_qar' => number_format($estimate, 2, '.', ''),
            'has_unpriced' => (int) (bool) array_filter($items, static fn ($i) => $i['unit_price'] === null),
            'artwork_path' => $artwork['path'] ?? null, 'artwork_name' => $artwork['original_name'] ?? null,
        ];
        $notify = (new Settings($this->app->db))->get('notify.email');
        $db = $this->app->db;
        $db->beginTransaction();
        try {
            [$id, $reference] = $quotes->insert($row, $items);
            $data = ['q' => $row + ['reference' => $reference], 'items' => $items, 'adminUrl' => $this->app->url("/admin/quotes/$id")];
            $outbox = new Outbox($db);
            $outbox->queue(new Message($notify, "New quote request $reference", $this->app->view->render('mail/quote-team', $data), $row['email'], 'quote-team'));
            if ($row['email']) {
                $outbox->queue(new Message($row['email'], "We received your request $reference", $this->app->view->render('mail/quote-customer', $data), $notify, 'quote-customer'));
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            $artworkStore->delete($artwork['path'] ?? null);
            // two identical requests at the same moment: the first one won
            if ($e instanceof \PDOException && $e->getCode() === '23000' && ($first = $quotes->referenceFor($key))) {
                return self::created($first);
            }
            throw $e;
        }
        $this->app->deferMail();
        return self::created($reference);
    }
}
