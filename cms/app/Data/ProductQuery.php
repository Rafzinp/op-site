<?php
namespace Oslo\Data;

final class ProductQuery
{
    public const PER_PAGE = 12;
    public const MAX_PAGE = 100;
    /** request value => [label, SQL] — sort SQL only ever comes from this map */
    public const SORTS = [
        'latest' => ['Latest', 'p.created_at DESC, p.id DESC'],
        'price_asc' => ['Price: low to high', 'p.price_qar IS NULL, p.price_qar ASC, p.id DESC'],
        'price_desc' => ['Price: high to low', 'p.price_qar IS NULL, p.price_qar DESC, p.id DESC'],
    ];

    public function __construct(
        public readonly string $q = '',
        public readonly ?string $category = null,
        public readonly array $materials = [],
        public readonly array $types = [],
        public readonly string $sort = 'latest',
        public readonly int $page = 1,
    ) {}

    public static function fromArray(array $get): self
    {
        $text = static fn (string $k): string => is_string($get[$k] ?? null) ? trim($get[$k]) : '';
        $ids = static fn (string $k): array => array_values(array_unique(array_map('intval',
            array_filter((array) ($get[$k] ?? []), static fn ($v) => is_string($v) && ctype_digit($v)))));
        $sort = $text('sort');
        return new self(
            mb_substr(mb_scrub($text('q')), 0, 100),
            $text('category') === '' ? null : mb_scrub($text('category')),
            $ids('material'),
            $ids('type'),
            isset(self::SORTS[$sort]) ? $sort : 'latest',
            max(1, min(self::MAX_PAGE, (int) $text('page'))),
        );
    }

    /** Address-bar parameters for this query, without defaults. */
    public function params(array $over = []): array
    {
        $params = array_replace(['q' => $this->q, 'category' => $this->category, 'material' => $this->materials, 'type' => $this->types,
            'sort' => $this->sort === 'latest' ? null : $this->sort, 'page' => $this->page > 1 ? $this->page : null], $over);
        return array_filter($params, static fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
