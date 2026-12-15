import { test, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';

async function openSidebar(page) {
    if (test.info().project.use.isMobile) {
        await page.locator('header [data-flux-sidebar-toggle]').click();
    }
}

async function signIn(page, email, password) {
    await page.locator('input[type=email]').fill(email);
    await page.locator('input[type=password]').fill(password);
    await page.locator('form button[type=submit]').click();
}

async function registerMember(request) {
    const email = randomUUID() + '@example.test';
    const password = randomUUID();
    const registration = await request.post('/api/v1/auth/register', {
        data: { name: 'Test Member', email, password, password_confirmation: password },
    });
    expect(registration.status()).toBe(201);
    const { token } = await registration.json();
    return { email, password, token };
}

test.beforeEach(async ({ page, baseURL }) => {
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.href === 'https://cdn.paddle.com/paddle/v2/paddle.js') {
            return route.fulfill({ contentType: 'application/javascript', body: 'window.Paddle = { Initialize() { window.checkoutReady = true; }, Environment: { set() {} } };' });
        }
        return url.origin === baseURL ? route.continue() : route.abort();
    });
});

test('a member registers, saves a goal and finds it after signing back in', async ({ page }) => {
    const email = randomUUID() + '@example.test';
    const password = randomUUID();
    const errors = [];
    page.on('pageerror', error => errors.push(error.stack || error.message));
    await page.goto('/dashboard');
    await expect(page).toHaveURL(/\/login$/);
    await page.locator('a[href$="/register"]').click();
    await page.locator('input[autocomplete="name"]').fill('Test Member');
    await page.locator('input[type=email]').fill(email);
    for (const field of await page.locator('input[type=password]').all()) {
        await field.fill(password);
    }
    await page.locator('form button[type=submit]').click();
    await expect(page).toHaveURL(/\/dashboard$/);
    await page.waitForLoadState('domcontentloaded');
    await expect(page.getByText('Hi, Test Member')).toBeVisible();
    await expect.poll(() => page.evaluate(() => window.checkoutReady), { soft: true }).toBe(true);

    await openSidebar(page);
    await page.locator('[data-flux-sidebar]').getByRole('link', { name: 'Goals', exact: true }).click();
    await expect(page).toHaveURL(/\/goals$/);
    await page.getByRole('button', { name: 'Add goal' }).click();
    const target = page.getByRole('spinbutton');
    await target.fill('68');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText(/\/ 68(?:\.0+)? kg/)).toBeVisible();
    await openSidebar(page);
    await page.locator('[data-flux-profile]').click();
    await page.getByText('Sign out', { exact: true }).click();
    await expect(page).toHaveURL(/\/login$/);
    await page.goto('/goals');
    await expect(page).toHaveURL(/\/login$/);
    await signIn(page, email, password);
    await expect(page).toHaveURL(/\/goals$/);
    await expect.poll(() => page.evaluate(() => window.checkoutReady), { soft: true }).toBe(true);
    await page.reload();
    await expect(page.getByText(/\/ 68(?:\.0+)? kg/)).toBeVisible();
    expect(errors).toEqual([]);
});

test('one stable scale reading survives retries and is visible in measurements', async ({ request, page }) => {
    const { email, password, token } = await registerMember(request);
    const headers = { Authorization: 'Bearer ' + token };
    const path = '/api/v1/scale-readings';
    const send = raw_hex => request.post(path, { headers, data: { raw_hex, source: 'app' } });
    const unstable = await send('0000ea0705180a1e00f401983a');
    expect(unstable.status()).toBe(202);
    expect(await unstable.json()).toMatchObject({ status: 'ignored', reason: 'unstable' });
    expect((await (await request.get(path, { headers })).json()).data).toHaveLength(0);
    expect((await send('0022ea0705180a1e00f401983a')).status()).toBe(201);
    expect((await send('0022ea0705180a1e00f401983a')).status()).toBe(200);
    expect((await (await request.get(path, { headers })).json()).data).toHaveLength(1);

    await page.goto('/login');
    await signIn(page, email, password);
    await expect(page).toHaveURL(/\/dashboard$/);
    await page.goto('/measurements');
    await expect(page.getByText('75 kg', { exact: true })).toHaveCount(1);
    await expect(page.getByText('75 kg', { exact: true })).toBeVisible();
});

test('a signed-in member can open each tracking page', async ({ page, request }) => {
    const { email, password } = await registerMember(request);
    await page.goto('/login');
    await signIn(page, email, password);
    await expect(page).toHaveURL(/\/dashboard$/);
    const errors = [];
    page.on('pageerror', error => errors.push([page.url(), error.message]));
    for (const path of [
        'dashboard', 'measurements', 'meals', 'medications', 'prescriptions', 'workouts',
        'goals', 'history', 'therapy', 'coach', 'profile', 'plan',
    ]) {
        const response = await page.goto('/' + path);
        expect(response.status(), path).toBe(200);
        expect(new URL(response.url()).pathname).toBe('/' + path);
        await expect(page.locator('[data-flux-main]')).toBeVisible();
    }
    expect(errors).toEqual([]);
});
