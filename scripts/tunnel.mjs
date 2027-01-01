// For testing on a phone through one tunnel to port 8000. Not for production.
//
// PHP's dev server sends pages without their length, and some tunnels (VS Code's) then
// wait forever for the rest. This sends whole replies with a length, and passes
// WebSockets under /app/ to Reverb, so port 8080 needs no tunnel of its own.
import { Buffer } from 'node:buffer';
import http from 'node:http';
import net from 'node:net';

const PORT = 8000;
const PHP = { host: '127.0.0.1', port: 8001 };
const REVERB = { host: '127.0.0.1', port: 8080 };

const server = http.createServer((req, res) => {
    const php = http.request({ ...PHP, method: req.method, path: req.url, headers: { ...req.headers, connection: 'close' } }, (reply) => {
        const parts = [];
        reply.on('data', (part) => parts.push(part));
        reply.on('error', () => res.destroy());
        reply.on('end', () => {
            const body = Buffer.concat(parts);
            const headers = { ...reply.headers };
            delete headers.connection;
            delete headers['transfer-encoding'];
            if (req.method !== 'HEAD' && reply.statusCode !== 204 && reply.statusCode !== 304) headers['content-length'] = body.length;
            res.writeHead(reply.statusCode, headers).end(body);
        });
    });
    php.on('error', () =>
        res.headersSent ? res.destroy() : res.writeHead(502, { 'content-type': 'text/plain' }).end('The app is not running on port 8001.'),
    );
    req.pipe(php);
});

server.on('upgrade', (req, socket, head) => {
    if (!req.url.startsWith('/app/')) return socket.destroy();
    const reverb = net.connect(REVERB, () => {
        const headers = [];
        for (let i = 0; i < req.rawHeaders.length; i += 2) headers.push(`${req.rawHeaders[i]}: ${req.rawHeaders[i + 1]}`);
        reverb.write(`GET ${req.url} HTTP/1.1\r\n${headers.join('\r\n')}\r\n\r\n`);
        reverb.write(head);
        reverb.pipe(socket).pipe(reverb);
    });
    reverb.on('error', () => socket.destroy());
    socket.on('error', () => reverb.destroy());
});

server.listen(PORT, '127.0.0.1', () => console.log(`Tunnel port ${PORT} -> app ${PHP.port}, live updates ${REVERB.port}`));
