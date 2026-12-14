import fs from 'node:fs';
import path from 'node:path';

const distDir = path.resolve('assets/dist');
const manifestPath = path.join(distDir, '.vite', 'manifest.json');

if (!fs.existsSync(manifestPath)) {
  console.error('Missing Vite manifest at:', manifestPath);
  process.exit(1);
}

const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
const requiredEntries = [
  'assets/src/css/public.css',
  'assets/src/js/public.js',
  'assets/src/css/frontend.css',
  'assets/src/css/auth.css',
  'assets/src/js/auth.js',
  'assets/src/css/admin.css',
  'assets/src/js/admin.js',
];

let failed = false;
for (const entry of requiredEntries) {
  const item = manifest[entry];
  if (!item || !item.file) {
    console.error(`Missing manifest entry: ${entry}`);
    failed = true;
    continue;
  }
  const outFile = path.join(distDir, item.file);
  if (!fs.existsSync(outFile)) {
    console.error(`Missing compiled file for ${entry}: ${outFile}`);
    failed = true;
    continue;
  }
  const sizeKb = (fs.statSync(outFile).size / 1024).toFixed(2);
  console.log(`OK ${entry} -> ${item.file} (${sizeKb} KB)`);

  for (const relAsset of [...(item.assets || []), ...(item.css || [])]) {
    const assetPath = path.join(distDir, relAsset);
    if (!fs.existsSync(assetPath)) {
      console.error(`Missing referenced asset for ${entry}: ${assetPath}`);
      failed = true;
    }
  }
}

for (const key of Object.keys(manifest)) {
  const item = manifest[key];
  if (item?.file) {
    const full = path.join(distDir, item.file);
    if (!fs.existsSync(full)) {
      console.error(`Missing manifest file ${key}: ${full}`);
      failed = true;
    }
  }
}

const indexPhpPath = path.resolve('index.php');
if (!fs.existsSync(indexPhpPath)) {
  console.error('Missing index.php public entrypoint.');
  failed = true;
} else {
  const indexPhp = fs.readFileSync(indexPhpPath, 'utf8');
  if (!indexPhp.includes("'assets/src/css/public.css'") || !indexPhp.includes("'assets/src/js/public.js'")) {
    console.error('index.php does not render public.css and public.js via renderViteAssets().');
    failed = true;
  }
}

if (failed) {
  process.exit(1);
}
console.log('Vite production build verification passed (manifest, assets, fonts, index.php link verified).');
