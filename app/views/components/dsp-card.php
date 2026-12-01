<?php
$variant ??= 'default';
$logoHeight ??= 22;
$releaseLabel ??= $site['release'];
// "Listen Now" everywhere except self-service pre-save cards, which pass 'presave'.
$cta ??= 'listen';
$ctaText = $cta === 'presave' ? 'Pre-save' : 'Listen Now';
$ctaVerb = $cta === 'presave' ? 'Pre-save' : 'Listen to';
$rowClass = $variant === 'glass'
    ? 'h-14 gap-4 bg-[#d9d9d9]/20 pl-6 pr-4'
    : 'gap-4 border border-white/10 bg-white/10 px-4 py-2 backdrop-blur-sm';
$logoWidth = (int) round($logoHeight * $platform['aspect']);
?>
<div class="flex items-center justify-between rounded-full <?= $rowClass ?>">
    <img src="<?= e($platform['icon']) ?>" alt="<?= e($platform['name']) ?>" height="<?= $logoHeight ?>" width="<?= $logoWidth ?>" loading="lazy" decoding="async" class="shrink-0 object-contain" style="height:<?= $logoHeight ?>px;width:<?= $logoWidth ?>px">
    <?php if ($platform['pending'] ?? false): ?>
        <span role="link" aria-disabled="true" aria-label="<?= e($platform['name']) ?> link coming soon" class="bg-white px-4 py-2 font-mono text-sm font-medium inline-flex items-center justify-center rounded-full text-black drop-shadow-[0_4px_2px_rgba(0,0,0,0.25)]"><?= e($ctaText) ?></span>
    <?php else: ?>
        <a href="<?= e($platform['href']) ?>" target="_blank" rel="noopener noreferrer" data-dsp="<?= e($platform['id']) ?>" aria-label="<?= e($ctaVerb) ?> <?= e($releaseLabel) ?> by <?= e($site['name']) ?> on <?= e($platform['name']) ?>" class="bg-white px-4 py-2 font-mono text-sm font-medium inline-flex items-center justify-center rounded-full text-black drop-shadow-[0_4px_2px_rgba(0,0,0,0.25)] transition-colors hover:brightness-95"><?= e($ctaText) ?></a>
    <?php endif; ?>
</div>
