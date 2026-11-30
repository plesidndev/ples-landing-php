import { copyFileSync, mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

// Production has no Node, so third-party browser files are copied into public/ and committed.
const root = new URL('../', import.meta.url);
const vendors = {
  swiper: ['swiper-bundle.min.js', 'swiper-bundle.min.css', 'LICENSE'],
  // Drag-and-drop ordering in /configuration.
  sortablejs: ['Sortable.min.js', 'LICENSE'],
};

for (const [name, files] of Object.entries(vendors)) {
  const destination = new URL(`public/assets/vendor/${name}/`, root);
  mkdirSync(destination, { recursive: true });
  for (const file of files) {
    copyFileSync(fileURLToPath(new URL(`node_modules/${name}/${file}`, root)), new URL(file, destination));
  }
}
