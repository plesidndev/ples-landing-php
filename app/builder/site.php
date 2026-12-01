<?php

declare(strict_types=1);

require __DIR__ . '/SiteSchema.php';
require __DIR__ . '/ImageUploader.php';

/**
 * Builds the $site array layout.php expects from a stored self-service document.
 * $base is the 'builder' entry from artists.php (shared values such as hub_url).
 *
 * A null document means nothing has been published yet: that renders a placeholder
 * that is neither indexed nor crawled, so an unfinished domain leaves no trace.
 */
function builder_site(?array $doc, array $base): array
{
    if ($doc === null) {
        return array_merge($base, [
            'view' => 'builder/empty', 'indexable' => false, 'crawlable' => false,
            'name' => 'Ples+ Connect', 'title' => 'Segera hadir | Ples+',
        ]);
    }

    $schema = SiteSchema::load();
    // Re-validated on every render: a hand-edited or older document still renders safely.
    [$doc] = $schema->sanitize($doc);
    $theme = $schema->theme($doc);
    $profile = $doc['profile'];
    $hero = $doc['hero'];

    $videos = [];
    $sameAs = [];
    $cards = [];
    foreach ($doc['blocks'] as $block) {
        // Video blocks and video elements inside cards both become VideoObject JSON-LD.
        $videoProps = $block['type'] === 'video' ? [$block['props']] : [];
        if ($block['type'] === 'card') {
            foreach ($block['props']['elements'] as $element) {
                if ($element['type'] === 'video') {
                    $videoProps[] = $element['props'];
                }
            }
        }
        foreach ($videoProps as $video) {
            if ($video['youtube'] !== '') {
                $videos[] = ['id' => $video['youtube'], 'href' => 'https://youtu.be/' . $video['youtube'], 'title' => $video['title'], 'poster' => ''];
                $sameAs[] = 'https://www.youtube.com/watch?v=' . $video['youtube'];
            }
        }

        // Streaming rows, from a links block or a card's dsp element. Keyed by block id, or
        // "<block id>.<element id>" for card elements. Pre-save links are not the recording
        // yet, so only "Listen Now" links count as sameAs.
        $streams = $block['type'] === 'links' ? [$block['id'] => [$block['props']['platforms'], true]] : [];
        if ($block['type'] === 'card') {
            foreach ($block['props']['elements'] as $element) {
                if ($element['type'] === 'dsp') {
                    $streams[$block['id'] . '.' . $element['id']] = [$element['props']['platforms'], $element['props']['cta'] === 'listen'];
                }
            }
        }
        foreach ($streams as $key => [$platforms, $isRelease]) {
            $cards[$key] = [];
            foreach ($platforms as $platformId => $link) {
                if ($link['active']) {
                    $cards[$key][] = ['id' => $platformId, 'href' => $link['href'], 'pending' => false] + $schema->brands()[$platformId];
                    if ($isRelease) {
                        $sameAs[] = $link['href'];
                    }
                }
            }
        }
    }

    $shareImage = $profile['share_image'] !== '' ? $profile['share_image'] : $hero['image'];
    $shareSize = $shareImage !== '' ? @getimagesize(public_path($shareImage)) : false;
    $background = $doc['theme']['background_color'] !== '' ? $doc['theme']['background_color'] : $theme['background'];

    // Every value here is a trusted config string or a validated #rrggbb, never free text.
    $style = '--bld-bg:' . $background . ';';
    foreach ($theme['vars'] as $name => $value) {
        $style .= '--bld-' . $name . ':' . $value . ';';
    }

    return array_merge($base, [
        'name' => $profile['name'],
        'release' => $profile['release'],
        'title' => $profile['name'] . ($profile['release'] !== '' ? ' — ' . $profile['release'] : '') . ' | Ples+',
        'description' => $profile['description'],
        'genre' => $profile['genre'],
        'theme_color' => $background,
        'og_image' => $shareSize ? $shareImage : '/images/global/og-image.jpg',
        'og_size' => $shareSize ? [(int) $shareSize[0], (int) $shareSize[1]] : [1200, 630],
        'og_image_alt' => $hero['image_alt'] !== '' ? $hero['image_alt'] : $profile['name'],
        'lcp_image' => $hero['image'],
        'lcp_image_desktop' => '',
        'video' => $videos[0] ?? ['id' => '', 'title' => '', 'poster' => ''],
        'videos' => $videos,
        'same_as' => array_values(array_unique($sameAs)),
        'builder' => [
            'doc' => $doc,
            'preset' => $doc['theme']['preset'],
            'style' => $style,
            'cards' => $cards,
        ],
    ]);
}
