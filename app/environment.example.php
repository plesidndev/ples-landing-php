<?php

return [
    // Use "default", "arta", "callii", "devadata", "blingsatan", "nyamnyamcheese", "obeiv", "kayl", "maf", "lili", "funfunforme", or "builder" (self-service page edited at /configuration). Leave empty to select by hostname.
    'artist_id' => '',
    // Leave empty to use the artist's production URL from artists.php.
    'site_url' => '',
    'ga_id' => '',
    'google_site_verification' => '',
    // Self-service data (draft, published, history). Absolute path outside public_html,
    // e.g. /home/<user>/domains/<subdomain>/ples-data. Empty uses <repo>/storage.
    'data_dir' => '',
    // Uploaded images, inside the served web root. Empty uses <document root>/uploads,
    // which is public_html/uploads on Hostinger. Never rsync with --delete over it.
    'uploads_dir' => '',
];
