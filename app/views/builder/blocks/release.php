<section class="bld-block bld-card bld-release" aria-labelledby="bld-<?= e($block['id']) ?>">
    <h2 id="bld-<?= e($block['id']) ?>">
        <?php if ($props['heading'] !== ''): ?><span class="bld-release-heading"><?= e($props['heading']) ?></span><?php endif; ?>
        <?= e($props['title']) ?>
    </h2>
    <?php if ($props['date'] !== ''): ?>
        <time class="bld-release-date" datetime="<?= e($props['date']) ?>"><?= e(SiteSchema::dateLabel($props['date'])) ?></time>
    <?php endif; ?>
    <?php if ($props['artwork'] !== ''): ?>
        <div class="bld-artwork"><?= responsive_img($props['artwork'], 'Cover ' . $props['title'], '(min-width: 768px) 395px, calc(100vw - 70px)', ['loading' => 'lazy', 'decoding' => 'async']) ?></div>
    <?php endif; ?>
</section>
