<?php

declare(strict_types=1);

// Card order follows this list. Shared by artists.php and the self-service builder.
// `hosts` is what a self-service link for that platform may point at, so an artist
// cannot paste a Spotify link into the TikTok button by mistake.
return [
    'spotify' => ['name' => 'Spotify', 'icon' => '/images/dsp/spotify.svg', 'aspect' => 90.19 / 29.53, 'hosts' => ['open.spotify.com', 'spotify.link']],
    'apple-music' => ['name' => 'Apple Music', 'icon' => '/images/dsp/apple-music.png', 'aspect' => 920 / 221, 'hosts' => ['music.apple.com']],
    'youtube-music' => ['name' => 'YouTube Music', 'icon' => '/images/dsp/youtube-music.svg', 'aspect' => 122 / 32, 'hosts' => ['music.youtube.com', 'youtube.com', 'www.youtube.com', 'youtu.be']],
    'tiktok' => ['name' => 'TikTok', 'icon' => '/images/dsp/tiktok.png', 'aspect' => 658 / 161, 'hosts' => ['tiktok.com', 'www.tiktok.com', 'vt.tiktok.com', 'vm.tiktok.com']],
];
