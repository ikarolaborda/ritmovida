import { defineConfig } from '@playwright/test';

const port = Number(process.env.E2E_PORT || 19386);
const baseURL = `http://127.0.0.1:${port}`;

export default defineConfig({
    testDir: './tests/e2e',
    use: {
        browserName: process.env.E2E_BROWSER || 'chromium',
        channel: process.env.E2E_CHANNEL,
        baseURL,
        locale: 'en-US',
        timezoneId: 'UTC',
        trace: 'retain-on-failure',
    },
    webServer: {
        command: `node tests/e2e/serve.mjs ${port}`,
        url: `${baseURL}/up`,
        reuseExistingServer: false,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
    },
    projects: [
        { name: 'desktop', use: { viewport: { width: 1440, height: 960 } } },
        { name: 'mobile', use: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } },
    ],
    workers: 1,
});
