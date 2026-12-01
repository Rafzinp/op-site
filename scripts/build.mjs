// Minified production copy in dist/. Source files stay readable and are never modified.
import { readFile, writeFile, mkdir, rm, readdir, copyFile } from 'node:fs/promises';
import { dirname, join, basename, extname, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { transform } from 'esbuild';
import { minify } from 'html-minifier-terser';

const root = fileURLToPath(new URL('..', import.meta.url));
const dist = join(root, 'dist');
// v2/ is a design draft whose images point at a local design server, so it is not deployed.
const SKIP = new Set(['node_modules', 'dist', 'scripts', 'v2', 'cms', 'docs', '.git']);

async function walk(dir) {
  const out = [];
  for (const entry of await readdir(dir, { withFileTypes: true })) {
    if (entry.name.startsWith('.') || (dir === root.replace(/\/$/, '') && SKIP.has(entry.name))) continue;
    const path = join(dir, entry.name);
    out.push(...(entry.isDirectory() ? await walk(path) : [path]));
  }
  return out;
}

const files = await walk(root.replace(/\/$/, ''));
const pages = files.filter((f) => extname(f) === '.html');
const assets = files.filter((f) => relative(root, f).startsWith('assets/'));
const text = new Map();
for (const f of [...pages, ...assets.filter((a) => /\.(css|js)$/.test(a))]) text.set(f, await readFile(f, 'utf8'));

// An asset ships only if a page, or a stylesheet or script that ships, names it.
const used = new Set();
const queue = [...pages];
while (queue.length) {
  const source = text.get(queue.shift()) ?? '';
  for (const asset of assets) {
    if (!used.has(asset) && source.includes(basename(asset))) {
      used.add(asset);
      queue.push(asset);
    }
  }
}

const htmlOptions = {
  collapseWhitespace: true,
  conservativeCollapse: true, // keep one space so inline elements never run together
  removeComments: true,
  minifyCSS: true,
  minifyJS: true,
};

await rm(dist, { recursive: true, force: true });
let before = 0;
let after = 0;
for (const file of [...pages, ...used]) {
  const target = join(dist, relative(root, file));
  await mkdir(dirname(target), { recursive: true });
  const ext = extname(file);
  if (ext === '.html' || ext === '.css' || ext === '.js') {
    const source = text.get(file);
    // transform() without bundling keeps top-level names such as window.opRequest intact.
    const output = ext === '.html'
      ? await minify(source, htmlOptions)
      : (await transform(source, { loader: ext.slice(1), minify: true, charset: 'utf8' })).code;
    await writeFile(target, output);
    before += Buffer.byteLength(source);
    after += Buffer.byteLength(output);
  } else {
    await copyFile(file, target);
  }
}

const kb = (n) => `${(n / 1024).toFixed(0)} KB`;
console.log(`dist/: ${pages.length} pages, ${used.size} assets`);
console.log(`HTML, CSS and JS: ${kb(before)} -> ${kb(after)}`);
console.log(`left out (unreferenced): ${assets.filter((a) => !used.has(a)).map((a) => relative(root, a)).join(', ') || 'none'}`);
