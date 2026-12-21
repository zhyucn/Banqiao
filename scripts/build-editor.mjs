import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { build } from 'esbuild';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const outDir = path.join(root, 'users', 'assets', 'vendor', 'tiptap');
const corePackage = JSON.parse(fs.readFileSync(path.join(root, 'node_modules', '@tiptap', 'core', 'package.json'), 'utf8'));
const version = corePackage.version;

fs.mkdirSync(outDir, { recursive: true });

const shared = {
    absWorkingDir: root,
    bundle: true,
    minify: true,
    legalComments: 'none',
    logLevel: 'info'
};

await build({
    ...shared,
    entryPoints: ['scripts/editor/tiptap-editor.js'],
    outfile: 'users/assets/vendor/tiptap/tiptap-editor.min.js',
    format: 'iife',
    globalName: 'BanqiaoTiptap',
    platform: 'browser',
    target: ['es2020'],
    banner: {
        js: `/*! Banqiao Tiptap editor bundle | Tiptap ${version} | MIT licenses: see the LICENSE-*.txt files in this directory. */`
    },
    define: {
        __TIPTAP_VERSION__: JSON.stringify(version)
    }
});

await build({
    ...shared,
    entryPoints: ['scripts/editor/tiptap-editor.css'],
    outfile: 'users/assets/vendor/tiptap/tiptap-editor.min.css'
});

fs.writeFileSync(path.join(outDir, 'VERSION'), version + '\n', 'utf8');

const licenses = [
    ['node_modules/@tiptap/core/LICENSE.md', 'LICENSE-tiptap.txt'],
    ['node_modules/@tiptap/pm/LICENSE', 'LICENSE-prosemirror.txt'],
    ['node_modules/@tiptap/pm/THIRD_PARTY_LICENSES.md', 'THIRD_PARTY_LICENSES.txt']
];
for (const [from, to] of licenses) {
    fs.copyFileSync(path.join(root, from), path.join(outDir, to));
}

const pnpmStore = path.join(root, 'node_modules', '.pnpm');
const linkifyPackage = fs.readdirSync(pnpmStore).find((name) => name.startsWith('linkifyjs@'));
if (linkifyPackage) {
    fs.copyFileSync(
        path.join(pnpmStore, linkifyPackage, 'node_modules', 'linkifyjs', 'LICENSE'),
        path.join(outDir, 'LICENSE-linkifyjs.txt')
    );
}

console.log(`Built Tiptap ${version} editor assets in ${path.relative(root, outDir)}`);
