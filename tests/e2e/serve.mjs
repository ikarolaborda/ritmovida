import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const port = Number(process.argv[2]);
const php = process.env.E2E_PHP || 'php';
if (!Number.isInteger(port) || port < 1024 || port > 65535 || existsSync('public/hot')) {
    throw new Error('Choose a valid test port and stop the Vite dev server before testing.');
}

const dir = mkdtempSync(join(tmpdir(), 'ritmovida-e2e-'));
process.on('exit', () => rmSync(dir, { recursive: true, force: true }));
const env = {
    PATH: process.env.PATH,
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
    APP_NAME: 'Ritmovida', APP_ENV: 'e2e', APP_DEBUG: 'false', APP_LOCALE: 'en',
    APP_URL: `http://127.0.0.1:${port}`,
    APP_CONFIG_CACHE: join(dir, 'config.php'),
    APP_ROUTES_CACHE: join(dir, 'routes.php'),
    APP_EVENTS_CACHE: join(dir, 'events.php'),
    VIEW_COMPILED_PATH: dir,
    DB_CONNECTION: 'sqlite', DB_DATABASE: join(dir, 'test.sqlite'), DB_URL: '',
    CACHE_STORE: 'array', SESSION_DRIVER: 'cookie', SESSION_SECURE_COOKIE: 'false',
    MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync', BROADCAST_CONNECTION: 'null',
    LOG_CHANNEL: 'stderr', BCRYPT_ROUNDS: '4',
    PADDLE_CLIENT_SIDE_TOKEN: 'test-only', PADDLE_SANDBOX: 'true',
};
writeFileSync(env.DB_DATABASE, '');
execFileSync(php, ['artisan', 'migrate', '--no-interaction'], { env, stdio: 'inherit' });
const server = spawn(php, [
    '-S', `127.0.0.1:${port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
], { cwd: 'public', env, stdio: 'inherit' });
for (const signal of ['SIGINT', 'SIGTERM']) {
    process.on(signal, () => server.kill(signal));
}
server.on('exit', code => process.exit(code || 0));
