<?php
$photos = array_map(static fn (array $photo): array => ['src' => $photo['image'], 'alt' => $photo['alt']],
    array_filter($props['photos'], static fn (array $photo): bool => $photo['image'] !== ''));
render('components/photo-carousel', ['photos' => $photos, 'label' => 'Galeri foto ' . $site['name'], 'className' => 'bld-gallery']);
