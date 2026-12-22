// Stands in for geckox.net in the browser tests: signs in whoever the test names, with calls signed like the real ones.
import { createHash, createHmac } from 'node:crypto';
import { createServer } from 'node:http';

const SECRET = 'e2e-secret';
const port = Number(process.argv[2] ?? 8123);
const TOOL = `http://127.0.0.1:${port}/tender`;
let account = null;

const signed = (path, request, body) => {
    const time = request.headers['x-gx-timestamp'];
    const text = ['tool-to-site', path, time, createHash('sha256').update(body).digest('hex')].join('\n');

    return request.headers['x-gx-signature'] === createHmac('sha256', SECRET).update(text).digest('hex');
};

createServer(async (request, response) => {
    let body = '';
    for await (const part of request) {
        body += part;
    }
    const url = new URL(request.url, TOOL);
    const json = (data, status = 200) => response.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify(data));
    if (url.pathname === '/test/account') {
        account = JSON.parse(body);

        return json({});
    }
    if (url.pathname.endsWith('/open')) {
        account.area = url.searchParams.get('area');

        return response.writeHead(302, { Location: `${TOOL}/sso?code=abc123&state=${url.searchParams.get('state')}` }).end();
    }
    if (url.pathname.startsWith('/api/')) {
        if (!signed(url.pathname, request, body)) {
            return json({}, 401);
        }

        return json({ ok: true, exists: true, admin: account.user.admin, ...account });
    }
    response
        .writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
        .end(`<title>geckox.net</title><h1>geckox.net ${url.pathname}</h1>`);
}).listen(port + 1, '127.0.0.1');
