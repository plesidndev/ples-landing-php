<section class="bld-block bld-video" aria-label="<?= e($props['title']) ?>">
    <?php render('components/video-card', ['video' => ['id' => $props['youtube'], 'title' => $props['title'], 'poster' => '']]); ?>
</section>
