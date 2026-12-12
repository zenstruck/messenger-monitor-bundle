import { readFile, writeFile } from 'node:fs/promises';
import { build } from 'esbuild';

await build({
    entryPoints: ['assets/monitor.js', 'assets/monitor.css'],
    outdir: 'public',
    bundle: true,
    minify: true,
    format: 'esm',
    target: 'es2020',
    legalComments: 'none',
});

const licenses = [
    ['Stimulus', 'node_modules/@hotwired/stimulus/LICENSE.md'],
    ['Popper', 'node_modules/@popperjs/core/LICENSE.md'],
    ['Bootstrap', 'node_modules/bootstrap/LICENSE'],
    ['Idiomorph', 'node_modules/idiomorph/LICENSE'],
];

const licenseContents = await Promise.all(licenses.map(async ([name, file]) =>
    `${name}\n\n${(await readFile(file, 'utf8')).trim()}\n`
));

await writeFile('public/THIRD_PARTY_LICENSES.txt', licenseContents.join('\n'));
