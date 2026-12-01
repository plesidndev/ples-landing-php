<?php
// "Kartu bebas": the artist's own sequence of elements. Every value was validated by
// SiteSchema; sizes and styles are fixed option keys, so they are safe in class names.
$classes = 'bld-block bld-free bld-free-' . $props['align'] . ' bld-radius-' . $props['radius'] . ($props['background'] === 'card' ? ' bld-card' : '');
?>
<section class="<?= e($classes) ?>" aria-label="<?= e(($props['elements'][0]['type'] ?? '') === 'heading' ? $props['elements'][0]['props']['text'] : 'Kartu') ?>">
    <?php foreach ($props['elements'] as $element): $p = $element['props']; ?>
        <?php switch ($element['type']):
            case 'heading': ?>
                <h2 class="bld-el-heading bld-size-<?= e($p['size']) ?> bld-font-<?= e($p['font']) ?>"><?= e($p['text']) ?></h2>
                <?php break;
            case 'text': ?>
                <div class="bld-el-text">
                    <?php foreach (preg_split("/\n{2,}/", $p['body']) ?: [] as $paragraph): ?>
                        <p><?= nl2br(e($paragraph), false) ?></p>
                    <?php endforeach; ?>
                </div>
                <?php break;
            case 'image': ?>
                <?php if ($p['image'] !== ''): ?>
                    <div class="bld-el-image"><?= responsive_img($p['image'], $p['alt'], '(min-width: 768px) 395px, calc(100vw - 70px)', ['loading' => 'lazy', 'decoding' => 'async']) ?></div>
                <?php endif; ?>
                <?php break;
            case 'button': ?>
                <?php if ($p['url'] !== ''): ?>
                    <a class="bld-el-button bld-button-<?= e($p['style']) ?>" href="<?= e($p['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($p['label']) ?></a>
                <?php endif; ?>
                <?php break;
            case 'video': ?>
                <?php if ($p['youtube'] !== ''): ?>
                    <div class="bld-el-video"><?php render('components/video-card', ['video' => ['id' => $p['youtube'], 'title' => $p['title'], 'poster' => '']]); ?></div>
                <?php endif; ?>
                <?php break;
            case 'dsp': ?>
                <?php $cards = $site['builder']['cards'][$block['id'] . '.' . $element['id']] ?? []; ?>
                <?php if ($cards !== []): ?>
                    <div class="bld-links">
                        <?php foreach ($cards as $platform) render('components/dsp-card', ['site' => $site, 'platform' => $platform, 'variant' => 'glass', 'logoHeight' => 27, 'cta' => $p['cta'], 'releaseLabel' => $site['release'] !== '' ? $site['release'] : 'music']); ?>
                    </div>
                <?php endif; ?>
                <?php break;
            case 'date': ?>
                <?php if ($p['date'] !== ''): ?>
                    <time class="bld-el-date bld-size-<?= e($p['size']) ?>" datetime="<?= e($p['date']) ?>"><?= e(SiteSchema::dateLabel($p['date'])) ?></time>
                <?php endif; ?>
                <?php break;
        endswitch; ?>
    <?php endforeach; ?>
</section>
