<?php
namespace Oslo\Service;

use Oslo\Data\Messages;
use Oslo\Data\Settings;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Mail\Message;
use Oslo\Mail\Outbox;
use Oslo\Security\FormGuard;
use Oslo\Security\RateLimiter;

final class ContactService
{
    public function __construct(private App $app) {}

    /** @return array{status: int, errors: array, values: array} status 303 means stored */
    public function submit(Request $req): array
    {
        $values = [];
        foreach (['name', 'email', 'company', 'topic', 'message', 'submission_key', 'started_at'] as $field) {
            $values[$field] = mb_scrub($req->input($field));
        }
        $result = static fn (int $status, array $errors = []) => ['status' => $status, 'errors' => $errors, 'values' => $values];
        $key = strtolower($values['submission_key']);
        if (!FormGuard::validKey($key)) {
            unset($values['submission_key']);
            return ['status' => 422, 'errors' => ['form' => 'Please send the form again.'], 'values' => $values];
        }
        $messages = new Messages($this->app->db);
        if ($messages->exists($key)) {
            return $result(303);
        }
        if (!FormGuard::passes($this->app->config, $req)) {
            return $result(422, ['form' => 'We could not accept that. Wait a few seconds and send again.']);
        }
        $errors = [];
        if ($values['name'] === '' || mb_strlen($values['name']) > 80) {
            $errors['name'] = 'Enter your name (up to 80 characters).';
        }
        if (strlen($values['email']) > 190 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (mb_strlen($values['company']) > 120) {
            $errors['company'] = 'Use 120 characters or fewer.';
        }
        if (!in_array($values['topic'], Messages::TOPICS, true)) {
            $errors['topic'] = 'Choose a topic from the list.';
        }
        if ($values['message'] === '' || mb_strlen($values['message']) > 4000) {
            $errors['message'] = 'Write a message of up to 4,000 characters.';
        }
        if ($errors) {
            return $result(422, $errors);
        }
        if (!(new RateLimiter($this->app->db))->hit('contact', $req->ip(), 5, 600)) {
            return $result(429, ['form' => 'Too many messages. Wait ten minutes, or message us on WhatsApp.']);
        }
        $notify = (new Settings($this->app->db))->get('notify.email');
        $db = $this->app->db;
        $db->beginTransaction();
        try {
            $id = $messages->insert(['submission_key' => $key] + $values);
            $data = ['m' => $values, 'adminUrl' => $this->app->url("/admin/messages/$id")];
            $outbox = new Outbox($db);
            $outbox->queue(new Message($notify, "New message: {$values['topic']}", $this->app->view->render('mail/contact-team', $data), $values['email'], 'contact-team'));
            $outbox->queue(new Message($values['email'], 'We received your message', $this->app->view->render('mail/contact-customer', $data), $notify, 'contact-customer'));
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            if ($e instanceof \PDOException && $e->getCode() === '23000' && $messages->exists($key)) {
                return $result(303);
            }
            throw $e;
        }
        $this->app->flushMail();
        return $result(303);
    }
}
