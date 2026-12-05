<?php /** @var array $blocks */
$main = false;
foreach ($blocks as $block) {
    if (!$block['visible']) {
        continue;
    }
    $type = $block['type'];
    // the hero and the strip sit above <main> when they come first
    if (!$main && $type !== 'home_hero' && $type !== 'home_strip') {
        echo "<main>\n";
        $main = true;
    }
    echo isset(\Oslo\Site\HomeBlocks::TYPES[$type])
        ? $view->render("sections/$type", ['d' => $block['data'] + \Oslo\Site\HomeBlocks::DEFAULTS[$type]])
        : \Oslo\Site\Sections::html($view, [$block]);
}
echo $main ? "</main>\n" : "<main></main>\n";
