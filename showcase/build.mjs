import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import esbuild from 'esbuild';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, '..');
const srcDir = path.join(__dirname, 'src');
const outDir = path.join(rootDir, 'docs');
const assetsOut = path.join(outDir, 'assets');

fs.mkdirSync(assetsOut, { recursive: true });

// 1. Copy public visual assets (logo, mailer icons, real admin screenshots) cleanly into docs/assets/.
fs.copyFileSync(
	path.join(rootDir, 'assets', 'images', 'core-smtp-logo.svg'),
	path.join(assetsOut, 'core-smtp-logo.svg')
);

for (const sub of ['mailers', 'docs']) {
	const fromSub = path.join(rootDir, 'assets', 'images', sub);
	const toSub = path.join(assetsOut, sub);
	fs.mkdirSync(toSub, { recursive: true });
	for (const entry of fs.readdirSync(fromSub)) {
		fs.copyFileSync(path.join(fromSub, entry), path.join(toSub, entry));
	}
}

// 2. Compile Tailwind CSS v4 stylesheet.
const twBin = path.join(
	rootDir,
	'node_modules',
	'.bin',
	process.platform === 'win32' ? 'tailwindcss.cmd' : 'tailwindcss'
);
execFileSync(
	twBin,
	['-i', path.join(srcDir, 'styles.css'), '-o', path.join(outDir, 'showcase.css'), '--minify'],
	{ stdio: 'inherit', shell: process.platform === 'win32' }
);

// 3. Bundle React 19 SPA with esbuild.
await esbuild.build({
	entryPoints: [path.join(srcDir, 'index.jsx')],
	bundle: true,
	minify: true,
	jsx: 'automatic',
	platform: 'browser',
	target: 'es2020',
	format: 'esm',
	outfile: path.join(outDir, 'showcase.js'),
});

console.log('Core SMTP GitHub Pages Showcase built cleanly into docs/');
