import fs from 'node:fs';
import path from 'node:path';

const manifestPath = path.resolve('assets/dist/.vite/manifest.json');
const indexHtmlPath = path.resolve('index.html');

if (fs.existsSync(manifestPath) && fs.existsSync(indexHtmlPath)) {
  const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
  const entry = manifest['assets/src/css/frontend.css'];
  if (entry && entry.file) {
    const html = fs.readFileSync(indexHtmlPath, 'utf8');
    const targetHref = `./assets/dist/${entry.file}`;
    const updated = html.replace(
      /(<link\s+rel="stylesheet"\s+href=")\.\/assets\/dist\/assets\/frontendCss[^"]*\.css("\s*\/?>)/,
      `$1${targetHref}$2`
    );
    if (updated !== html) {
      fs.writeFileSync(indexHtmlPath, updated);
      console.log(`Synchronized index.html stylesheet -> ${targetHref}`);
    }
  }
}
