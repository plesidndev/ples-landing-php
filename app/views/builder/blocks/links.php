<?php $cards = $site['builder']['cards'][$block['id']] ?? []; ?>
<?php if ($cards !== []): ?>
<section class="bld-block" <?= $props['heading'] !== '' ? 'aria-labelledby="bld-' . e($block['id']) . '"' : 'aria-label="Dengarkan ' . e($site['name']) . '"' ?>>
    <?php if ($props['heading'] !== ''): ?><h2 id="bld-<?= e($block['id']) ?>"><?= e($props['heading']) ?></h2><?php endif; ?>
    <div class="bld-links">
        <?php foreach ($cards as $platform) render('components/dsp-card', ['site' => $site, 'platform' => $platform, 'variant' => 'glass', 'logoHeight' => 27, 'releaseLabel' => $site['release'] !== '' ? $site['release'] : 'music']); ?>
    </div>
</section>
<?php endif; ?>
