<section class="bld-block bld-card bld-text" <?= $props['heading'] !== '' ? 'aria-labelledby="bld-' . e($block['id']) . '"' : '' ?>>
    <?php if ($props['heading'] !== ''): ?><h2 id="bld-<?= e($block['id']) ?>"><?= e($props['heading']) ?></h2><?php endif; ?>
    <?php foreach (preg_split("/\n{2,}/", $props['body']) ?: [] as $paragraph): ?>
        <p><?= nl2br(e($paragraph), false) ?></p>
    <?php endforeach; ?>
</section>
