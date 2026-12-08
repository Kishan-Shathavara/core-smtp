import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const docsDir = path.resolve(__dirname, '..', 'docs');
const port = Number(process.env.PORT || 4173);

const MIME = {
	'.html': 'text/html; charset=utf-8',
	'.js': 'application/javascript; charset=utf-8',
	'.css': 'text/css; charset=utf-8',
	'.svg': 'image/svg+xml',
	'.webp': 'image/webp',
	'.avif': 'image/avif',
	'.png': 'image/png',
	'.json': 'application/json; charset=utf-8',
};

const server = http.createServer((req, res) => {
	const rawPath = (req.url || '/').split('?')[0];
	let rel = decodeURIComponent(rawPath).replace(/^\/+/, '');
	if (!rel || rel.endsWith('/')) rel += 'index.html';
	const filePath = path.resolve(docsDir, rel);

	if (!filePath.startsWith(docsDir)) {
		res.writeHead(403);
		res.end('Forbidden');
		return;
	}

	const target = fs.existsSync(filePath) && fs.statSync(filePath).isFile() ? filePath : path.join(docsDir, 'index.html');
	const ext = path.extname(target).toLowerCase();
	res.writeHead(200, { 'Content-Type': MIME[ext] || 'application/octet-stream' });
	fs.createReadStream(target).pipe(res);
});

server.listen(port, '127.0.0.1', () => {
	console.log(`Core SMTP Showcase preview running at http://127.0.0.1:${port}/`);
});
