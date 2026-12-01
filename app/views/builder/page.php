<?php
// Self-service page: the shared sticky-portrait layout (see nyamnyamcheese), with every
// colour and font coming from the theme's CSS variables in $site['builder']['style'].
$builder = $site['builder'];
$doc = $builder['doc'];
$hero = $doc['hero'];
?>
<main class="bld bld-<?= e($builder['preset']) ?> relative flex-1 overflow-clip" style="<?= e($builder['style']) ?>">
    <?php if ($doc['theme']['background_image'] !== ''): ?>
        <div class="bld-background" aria-hidden="true"><?= responsive_img($doc['theme']['background_image'], '', '100vw', ['decoding' => 'async']) ?></div>
    <?php endif; ?>
    <?php render('components/artist-header', ['site' => $site, 'maxWidth' => 'max-w-[402px] md:max-w-none', 'leftClass' => 'h-[31px] w-[136px] object-contain object-left', 'rightClass' => 'h-[27px] w-[24px]']); ?>
    <h1 class="sr-only"><?= e($site['name']) ?><?= $site['release'] !== '' ? ' — ' . e($site['release']) : '' ?></h1>

    <div class="bld-layout relative">
        <section class="bld-portrait" aria-label="<?= e($site['name']) ?>">
            <?php if ($hero['image'] !== ''): ?>
                <div class="bld-hero bld-focus-<?= e($hero['focus']) ?>"><?= responsive_img($hero['image'], $hero['image_alt'], '(min-width: 768px) 50vw, 402px', ['fetchpriority' => 'high', 'decoding' => 'async']) ?></div>
            <?php else: ?>
                <div class="bld-hero bld-hero-empty" aria-hidden="true"></div>
            <?php endif; ?>
            <div class="bld-wordmark">
                <?php if ($hero['wordmark'] !== ''): ?>
                    <?= responsive_img($hero['wordmark'], $site['name'], '(min-width: 768px) 40vw, 360px', ['decoding' => 'async']) ?>
                <?php else: ?>
                    <p class="bld-wordmark-text" aria-hidden="true"><?= e($site['name']) ?></p>
                <?php endif; ?>
            </div>
        </section>

        <div class="bld-content">
            <?php foreach ($doc['blocks'] as $block): ?>
                <?php render('builder/blocks/' . $block['type'], ['site' => $site, 'block' => $block, 'props' => $block['props']]); ?>
            <?php endforeach; ?>
            <?php render('components/footer', ['site' => $site]); ?>
        </div>
    </div>
</main>
