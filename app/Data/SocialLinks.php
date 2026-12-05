<?php
namespace Oslo\Data;

use Oslo\Db;
use PDO;

/** The social media links in the website's header and footer. */
final class SocialLinks
{
    public const PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'x' => 'X', 'custom' => 'Custom'];

    public function __construct(private PDO $db) {}

    public function all(): array
    {
        return $this->db->query('SELECT * FROM social_links ORDER BY sort, id')->fetchAll();
    }

    /** What visitors see: only the links that are switched on. */
    public function enabled(): array
    {
        return $this->db->query('SELECT * FROM social_links WHERE enabled = 1 ORDER BY sort, id')->fetchAll();
    }

    public function find(int $id): ?array
    {
        return Db::run($this->db, 'SELECT * FROM social_links WHERE id = ?', [$id])->fetch() ?: null;
    }

    /** @param array{platform: string, label: string, url: string, icon_path: string, in_header: int, in_footer: int, enabled: int} $v */
    public function save(?int $id, array $v): void
    {
        $values = [$v['platform'], $v['label'], $v['url'], $v['icon_path'], $v['in_header'], $v['in_footer'], $v['enabled']];
        if ($id === null) {
            $sort = 1 + (int) $this->db->query('SELECT COALESCE(MAX(sort), 0) FROM social_links')->fetchColumn();
            Db::run($this->db, 'INSERT INTO social_links (platform, label, url, icon_path, in_header, in_footer, enabled, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $sort]);
        } else {
            Db::run($this->db, 'UPDATE social_links SET platform = ?, label = ?, url = ?, icon_path = ?, in_header = ?, in_footer = ?, enabled = ? WHERE id = ?', [...$values, $id]);
        }
    }

    public function toggle(int $id): void
    {
        Db::run($this->db, 'UPDATE social_links SET enabled = 1 - enabled WHERE id = ?', [$id]);
    }

    /** Swaps a link with its neighbour; $by is -1 for earlier, 1 for later. */
    public function move(int $id, int $by): void
    {
        $ids = array_map('intval', array_column($this->all(), 'id'));
        $at = array_search($id, $ids, true);
        if ($at === false || !isset($ids[$at + $by])) {
            return;
        }
        [$ids[$at], $ids[$at + $by]] = [$ids[$at + $by], $ids[$at]];
        foreach ($ids as $i => $each) {
            Db::run($this->db, 'UPDATE social_links SET sort = ? WHERE id = ?', [$i + 1, $each]);
        }
    }

    public function delete(int $id): void
    {
        Db::run($this->db, 'DELETE FROM social_links WHERE id = ?', [$id]);
    }
}
