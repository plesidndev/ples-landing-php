<?php

declare(strict_types=1);

/**
 * Everything an artist can set on a self-service page. The admin form is generated
 * from this, and SiteSchema validates every save against it, so a new block is one
 * entry here plus one view in app/views/builder/blocks/<type>.php.
 *
 * Field types: text, textarea, url, youtube, image, color, date, select, platforms, list.
 * Common keys: label, help, required, max (characters, or items for list), default.
 * Labels are Indonesian because artists read them.
 */
return [
    // Theme values become CSS variables on <main>, so they must be static, trusted
    // strings — never put user input here. Fonts are the ones already in app.css.
    'themes' => [
        'glass' => [
            'label' => 'Glass', 'background' => '#260807',
            'vars' => [
                'text' => '#ffffff', 'muted' => 'rgb(255 255 255 / .7)',
                'card' => 'rgb(217 217 217 / .2)', 'card-border' => 'rgb(255 255 255 / .45)', 'card-blur' => '10px',
                'link-card' => 'rgb(217 217 217 / .2)', 'link-border' => 'rgb(255 255 255 / .45)',
                'button' => '#ffffff', 'button-text' => '#000000',
                'scrim' => 'rgb(0 0 0 / .25)', 'display' => '"Bebas Neue", sans-serif',
            ],
        ],
        'solid' => [
            'label' => 'Solid Dark', 'background' => '#111111',
            'vars' => [
                'text' => '#ffffff', 'muted' => 'rgb(255 255 255 / .65)',
                'card' => '#1f1f1f', 'card-border' => 'rgb(255 255 255 / .12)', 'card-blur' => '0px',
                'link-card' => '#1f1f1f', 'link-border' => 'rgb(255 255 255 / .12)',
                'button' => '#ffffff', 'button-text' => '#000000',
                'scrim' => 'rgb(0 0 0 / .55)', 'display' => '"Koulen", sans-serif',
            ],
        ],
        'light' => [
            'label' => 'Light', 'background' => '#f2efe9',
            'vars' => [
                'text' => '#111111', 'muted' => 'rgb(17 17 17 / .65)',
                'card' => '#ffffff', 'card-border' => 'rgb(0 0 0 / .1)', 'card-blur' => '0px',
                // DSP logos are white artwork, so the link rows stay dark in every theme.
                'link-card' => '#111111', 'link-border' => 'rgb(0 0 0 / .1)',
                'button' => '#ffffff', 'button-text' => '#000000',
                'scrim' => 'rgb(255 255 255 / .45)', 'display' => '"Krona One", sans-serif',
            ],
        ],
    ],

    // Always present, in this order, outside the drag-and-drop list.
    'sections' => [
        'profile' => [
            'label' => 'Profil & SEO',
            'fields' => [
                'name' => ['type' => 'text', 'label' => 'Nama artis', 'required' => true, 'max' => 60],
                'release' => ['type' => 'text', 'label' => 'Judul rilis', 'max' => 60, 'help' => 'Muncul di judul halaman dan hasil Google.'],
                'description' => ['type' => 'textarea', 'label' => 'Deskripsi singkat', 'required' => true, 'max' => 160, 'help' => 'Teks yang muncul di Google dan saat link dibagikan.'],
                'genre' => ['type' => 'text', 'label' => 'Genre', 'max' => 40],
                'share_image' => ['type' => 'image', 'label' => 'Gambar saat link dibagikan', 'help' => 'Ideal 1200×630. Kosongkan untuk memakai foto utama.'],
            ],
        ],
        'hero' => [
            'label' => 'Foto utama',
            'fields' => [
                'image' => ['type' => 'image', 'label' => 'Foto utama', 'required' => true, 'help' => 'Foto potret, minimal lebar 1200px.'],
                'image_alt' => ['type' => 'text', 'label' => 'Deskripsi foto', 'max' => 150, 'help' => 'Untuk pembaca layar, contoh: "Band berdiri di gudang".'],
                'focus' => ['type' => 'select', 'label' => 'Bagian foto yang diutamakan', 'default' => 'center',
                    'options' => ['top' => 'Atas', 'center' => 'Tengah', 'bottom' => 'Bawah']],
                'wordmark' => ['type' => 'image', 'label' => 'Logo / wordmark', 'help' => 'PNG transparan. Kalau kosong, nama artis ditulis sebagai teks.'],
            ],
        ],
        'theme' => [
            'label' => 'Tema',
            'fields' => [
                'preset' => ['type' => 'select', 'label' => 'Gaya', 'default' => 'glass', 'options' => 'themes'],
                'background_color' => ['type' => 'color', 'label' => 'Warna background', 'help' => 'Kosongkan untuk warna bawaan gaya.'],
                'background_image' => ['type' => 'image', 'label' => 'Gambar background'],
            ],
        ],
    ],

    'max_blocks' => 12,

    // Orderable by the artist. Each type renders app/views/builder/blocks/<type>.php.
    'blocks' => [
        'release' => [
            'label' => 'Rilis',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Label', 'max' => 30, 'default' => 'OUT NOW!!'],
                'title' => ['type' => 'text', 'label' => 'Judul', 'required' => true, 'max' => 60],
                'date' => ['type' => 'date', 'label' => 'Tanggal rilis'],
                'artwork' => ['type' => 'image', 'label' => 'Cover art'],
            ],
        ],
        'video' => [
            'label' => 'Video YouTube',
            'fields' => [
                'youtube' => ['type' => 'youtube', 'label' => 'Link YouTube', 'required' => true],
                'title' => ['type' => 'text', 'label' => 'Judul video', 'required' => true, 'max' => 100],
            ],
        ],
        'links' => [
            'label' => 'Tombol streaming',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Judul', 'max' => 40],
                'platforms' => ['type' => 'platforms', 'label' => 'Platform', 'required' => true],
            ],
        ],
        'gallery' => [
            'label' => 'Galeri foto',
            'fields' => [
                'photos' => ['type' => 'list', 'label' => 'Foto', 'required' => true, 'max' => 8, 'fields' => [
                    'image' => ['type' => 'image', 'label' => 'Foto', 'required' => true],
                    'alt' => ['type' => 'text', 'label' => 'Deskripsi foto', 'max' => 150],
                ]],
            ],
        ],
        'text' => [
            'label' => 'Teks',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Judul', 'max' => 60],
                'body' => ['type' => 'textarea', 'label' => 'Isi', 'required' => true, 'max' => 1000],
            ],
        ],
    ],
];
