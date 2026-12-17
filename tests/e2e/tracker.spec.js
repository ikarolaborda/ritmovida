import { test, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';

const sections = [
    ['measurements', 'Measurements'], ['meals', 'Meals'], ['medications', 'Medications'],
    ['prescriptions', 'Prescriptions'], ['workouts', 'Workouts'], ['goals', 'Goals'],
    ['history', 'History'], ['therapy', 'Sessions', 'Counselling sessions'],
    ['coach', 'Coach', 'Health Coach'], ['dashboard', 'Dashboard', 'Hi, :name'],
];

function translator(locale) {
    if (locale === 'en') {
        return key => key;
    }
    const translations = JSON.parse(readFileSync(new URL(`../../lang/${locale}.json`, import.meta.url), 'utf8'));
    return key => {
        expect(translations[key], `Missing ${locale} translation for ${key}`).toBeTruthy();
        return translations[key];
    };
}

async function checkViewport(page) {
    await expect.poll(() => page.evaluate(() => {
        const root = document.documentElement;
        return root.scrollWidth - root.clientWidth;
    }), { message: `Page overflows horizontally at ${page.url()}`, soft: true }).toBeLessThanOrEqual(1);
}

async function openSidebar(page) {
    if (test.info().project.use.isMobile) {
        await page.locator('header [data-flux-sidebar-toggle]').click();
    }
    await expect(page.locator('[data-flux-sidebar]')).toBeInViewport();
}

async function openSection(page, path, label, account = false) {
    await openSidebar(page);
    const sidebar = page.locator('[data-flux-sidebar]');
    if (account) {
        await sidebar.locator('[data-flux-profile]').click();
        await page.locator('[data-flux-menu]').getByText(label, { exact: true }).click();
    } else {
        await sidebar.getByRole('link', { name: label, exact: true }).click();
    }
    await expect(page).toHaveURL('/' + path);
    if (test.info().project.use.isMobile) {
        await expect(sidebar).toHaveAttribute('data-flux-sidebar-collapsed-mobile');
        await expect(sidebar.locator('[data-flux-profile]')).not.toBeInViewport();
    }
    if (!account) {
        await expect(sidebar.locator('[data-flux-navlist-item][data-current]')).toHaveText(label);
    }
}

async function signIn(page, email, password) {
    await page.locator('input[type=email]').fill(email);
    await page.locator('input[type=password]').fill(password);
    await page.locator('form[wire\\:submit="login"] button[type=submit]').click();
}

async function registerMember(request, locale = 'en') {
    const email = randomUUID() + '@example.test';
    const password = randomUUID();
    const registration = await request.post('/api/v1/auth/register', {
        data: { name: 'Test Member', email, password, password_confirmation: password },
    });
    expect(registration.status()).toBe(201);
    const { token } = await registration.json();
    if (locale !== 'en') {
        const response = await request.put('/api/v1/profile', {
            headers: { Authorization: 'Bearer ' + token }, data: { locale },
        });
        expect(response.ok()).toBe(true);
    }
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

test.afterEach(async ({ page }) => {
    expect(await page.pageErrors({ filter: 'all' })).toEqual([]);
});

test('guest forms and quick add wait for their scripts on a slow connection', async ({ page, request }) => {
    const { email, password } = await registerMember(request);
    const nav = test.info().project.use.isMobile ? page.getByTestId('mobile-nav') : page.locator('[data-flux-sidebar]');

    async function checkBeforeReady(navigate, control) {
        const gate = Promise.withResolvers();
        await page.route('**/flux/flux*.js*', async route => {
            await gate.promise;
            await route.continue();
        }, { times: 1 });
        try {
            await navigate();
            await expect(control).toBeAttached();
            await expect(control).toBeHidden();
        } finally {
            gate.resolve();
        }
        await expect(control).toBeVisible();
    }

    for (const path of ['/register', '/login']) {
        await checkBeforeReady(() => page.goto(path, { waitUntil: 'commit' }), page.locator('input[type=email]'));
    }
    await signIn(page, email, 'wrong-password');
    await expect(page.getByRole('alert')).toBeVisible();
    await expect(page.locator('input[type=email]')).toHaveValue(email);
    const quickAdd = nav.getByTestId('quick-add');
    await checkBeforeReady(() => signIn(page, email, password), quickAdd);
    await quickAdd.click();
    await expect(nav.getByText('Log meal', { exact: true })).toBeVisible();
});

for (const locale of ['en', 'pt_BR', 'nl_BE']) {
    const t = translator(locale);
    const lang = locale.replace('_', '-');

    test(`${lang}: quick add pairs a scale and keeps it connected after a reading`, async ({ page, request }) => {
        await page.addInitScript(() => {
            const weight = Object.assign(new EventTarget(), {
                async startNotifications() {},
                async stopNotifications() {},
            });
            const service = { getCharacteristic: async () => weight };
            const server = { getPrimaryService: async () => service };
            const device = Object.assign(new EventTarget(), {
                id: 'synthetic-scale',
                gatt: { connected: true, connect: async () => server, disconnect() { this.connected = false; } },
            });
            Object.defineProperty(navigator, 'bluetooth', {
                value: { getDevices: async () => [], requestDevice: async () => device },
            });
            window.sendWeight = bytes => {
                weight.value = new DataView(new Uint8Array(bytes).buffer);
                weight.dispatchEvent(new Event('characteristicvaluechanged'));
            };
        });
        const { email, password } = await registerMember(request, locale);
        await page.goto('/login');
        await signIn(page, email, password);
        await expect(page).toHaveURL('/dashboard');
        const nav = test.info().project.use.isMobile ? page.getByTestId('mobile-nav') : page.locator('[data-flux-sidebar]');
        await nav.getByTestId('quick-add').click();
        await nav.locator('[data-flux-menu]').getByText(t('Measurements'), { exact: true }).click();
        await expect(page).toHaveURL('/measurements?add=1');
        const main = page.locator('[data-flux-main]');
        const connect = main.getByRole('button', { name: t('Connect scale'), exact: true });
        const disconnect = main.getByRole('button', { name: t('Disconnect'), exact: true });
        await connect.click();
        await expect(disconnect).toBeVisible();
        await page.evaluate(bytes => window.sendWeight(bytes), [...Buffer.from('0022ea0705180a1e00f401983a', 'hex')]);
        await expect(main.getByRole('link', { name: t('Details'), exact: true })).toBeVisible();
        await expect(main).toContainText('75 kg');
        await expect(disconnect).toBeVisible();
        await disconnect.click();
        await expect(connect).toBeEnabled();
        await expect(disconnect).toBeHidden();
    });

    test(`${lang}: a retried scale reading appears once in measurements and updates the weight chart`, async ({ request, page }) => {
        const { email, password, token } = await registerMember(request, locale);
        const headers = { Authorization: 'Bearer ' + token };
        const path = '/api/v1/scale-readings';
        const daysAgo = days => new Date(Date.now() - days * 86_400_000).toISOString();
        const measured_at = daysAgo(120);
        const send = raw_hex => request.post(path, { headers, data: { raw_hex, measured_at, source: 'app' } });
        const unstable = await send('0000ea0705180a1e00f401983a');
        expect(unstable.status()).toBe(202);
        expect(await unstable.json()).toMatchObject({ status: 'ignored', reason: 'unstable' });
        expect((await (await request.get(path, { headers })).json()).data).toHaveLength(0);
        expect((await send('0022ea0705180a1e00f401983a')).status()).toBe(201);
        expect((await send('0022ea0705180a1e00f401983a')).status()).toBe(200);
        const { data } = await (await request.get(path, { headers })).json();
        expect(data).toHaveLength(1);

        await page.goto('/login');
        await signIn(page, email, password);
        await expect(page).toHaveURL(/\/dashboard$/);
        await expect(page.locator('html')).toHaveAttribute('lang', lang);
        const progress = page.getByTestId('weight-progress');
        const plot = progress.getByRole('img', { name: t('Weight trend') });
        await expect(progress).toContainText('75 kg');
        const changes = page.getByTestId('weight-changes');
        await expect(changes).toContainText(t('No data'));
        await expect(changes).not.toContainText(t('No change'));
        const older = await request.post(path, { headers, data: { weight_g: 77_000, measured_at: daysAgo(270), source: 'app' } });
        expect(older.status()).toBe(201);
        await page.reload();
        for (const range of ['6M', '1Y', '90D', 'All']) {
            const button = progress.getByRole('button', { name: t(range), exact: true });
            await button.click();
            await expect(button).toHaveAttribute('aria-pressed', 'true');
            await expect(progress.locator('[aria-pressed="true"]')).toHaveCount(1);
            if (range === '90D') {
                await expect(plot).toBeHidden();
                await expect(progress.getByText(t('No readings in this period'))).toBeVisible();
            } else {
                await expect(plot).toBeVisible();
                await expect.poll(() => plot.evaluate(canvas => {
                    if (!canvas.width || !canvas.height) return false;
                    const pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
                    return pixels.some(channel => channel !== 0);
                })).toBe(true);
            }
        }
        await expect(changes).toContainText('-2 kg');
        await checkViewport(page);
        if (test.info().project.use.isMobile) {
            await page.getByTestId('mobile-nav').locator('a[href$="/measurements"]').click();
            await expect(page).toHaveURL('/measurements');
        } else {
            await openSection(page, 'measurements', t('Measurements'));
        }
        await expect(page.getByText('75 kg', { exact: true })).toHaveCount(1);
        await expect(page.getByText('75 kg', { exact: true })).toBeVisible();
        await checkViewport(page);
        const details = '/measurements/' + data[0].id;
        await page.locator(`a[href$="${details}"]`).click();
        await expect(page).toHaveURL(details);
        await expect(page.getByText('75 kg', { exact: true })).toBeVisible();
        await checkViewport(page);
    });

    test(`${lang}: medication edits can be cancelled or saved and removal requires confirmation`, async ({ page, request }) => {
        const { email, password } = await registerMember(request, locale);
        await page.goto('/login');
        await signIn(page, email, password);
        await expect(page).toHaveURL('/dashboard');
        await openSection(page, 'medications', t('Medications'));
        const form = page.locator('form[wire\\:submit="save"]');
        const name = form.getByLabel(t('Name'), { exact: true });
        const save = form.getByRole('button', { name: t('Save'), exact: true });
        const edit = page.getByRole('button', { name: t('Edit'), exact: true });
        const remove = page.getByRole('button', { name: t('Delete'), exact: true });
        await name.fill('Test medication');
        await save.click();
        await expect(page.getByText('Test medication', { exact: true })).toBeVisible();
        await checkViewport(page);
        const filter = page.getByRole('group', { name: t('Status'), exact: true });
        await filter.getByRole('button', { name: t('Inactive'), exact: true }).click();
        await expect(page.getByText(t('No medications match this filter.'))).toBeVisible();
        await expect(edit).toBeHidden();
        await filter.getByRole('button', { name: t('Active'), exact: true }).click();
        await edit.click();
        await expect(name).toHaveValue('Test medication');
        await name.fill('Discarded draft');
        await form.getByRole('button', { name: t('Cancel') }).click();
        await expect(name).toHaveValue('');
        await edit.click();
        await expect(name).toHaveValue('Test medication');
        await name.fill('Updated medication');
        await save.click();
        await expect(page.getByText('Updated medication', { exact: true })).toBeVisible();
        await page.reload();
        const saved = page.getByText('Updated medication', { exact: true });
        await expect(saved).toBeVisible();
        page.once('dialog', dialog => dialog.dismiss());
        await remove.click();
        await expect(saved).toBeVisible();
        page.once('dialog', dialog => dialog.accept());
        await remove.click();
        await expect(saved).toHaveCount(0);
        await page.reload();
        await expect(page).toHaveURL('/medications');
        await expect(saved).toHaveCount(0);
    });

    test(`${lang}: a signed-in member can open each tracking page at compact widths in dark mode`, async ({ page, request }) => {
        const mobile = test.info().project.use.isMobile;
        await page.emulateMedia({ colorScheme: 'dark' });
        const { email, password } = await registerMember(request, locale);
        await page.goto('/login');
        // Firefox needs a document with viewport metadata before resizing a mobile page.
        await page.setViewportSize(mobile ? { width: 320, height: 568 } : { width: 1024, height: 768 });
        await checkViewport(page);
        await signIn(page, email, password);
        await expect(page).toHaveURL(/\/dashboard$/);
        for (const path of [...sections.map(([path]) => path), 'profile', 'plan']) {
            const response = await page.goto('/' + path);
            expect(response.status(), path).toBe(200);
            expect(new URL(response.url()).pathname).toBe('/' + path);
            await expect(page.locator('html')).toHaveClass(/\bdark\b/);
            await expect(page.locator('html')).toHaveAttribute('lang', lang);
            await expect(page.locator('[data-flux-main]')).toBeVisible();
            await checkViewport(page);
        }
    });

    test(`${lang}: booking requires consent and the chosen time survives a reload and cancellation`, async ({ page, request }) => {
        const { email, password } = await registerMember(request, locale);
        await page.goto('/therapy');
        await signIn(page, email, password);
        await expect(page).toHaveURL('/therapy');
        await page.waitForLoadState('domcontentloaded');
        const main = page.locator('[data-flux-main]');
        const button = key => main.getByRole('button', { name: t(key), exact: true });
        await main.getByText(t('Complete profile'), { exact: true }).click();
        await expect(page).toHaveURL('/profile');
        await main.locator('input[name="dob"]').fill('1990-02-25');
        await main.locator('input[name="timezone"]').fill('Europe/Brussels');
        await button('Save changes').click();
        await expect(main.getByText(t('Profile updated.'), { exact: true })).toBeVisible();
        await page.goto('/therapy');
        const slot = main.locator('[data-flux-radio-cards]').first();
        const start = (await slot.innerText()).match(/\d{2}:\d{2}/)?.[0];
        expect(start).toBeTruthy();
        await slot.click();
        await button('Book this session').click();
        const requiredConsent = {
            en: 'To book, consent to sharing your name and session time.',
            pt_BR: 'Para agendar, autorize o compartilhamento do seu nome e do horário da sessão.',
            nl_BE: 'Geef toestemming om je naam en het tijdstip van de afspraak te delen voordat je boekt.',
        };
        await expect(main.getByText(requiredConsent[locale], { exact: true })).toBeVisible();
        await expect(main.locator('time')).toHaveCount(0);
        await main.getByRole('checkbox').click();
        await button('Book this session').click();
        await expect(main.getByText(t('Your session is booked.'), { exact: true })).toBeVisible();
        await page.reload();
        await expect(main.locator('time')).toHaveAttribute('datetime', new RegExp('T' + start));
        await checkViewport(page);
        page.once('dialog', dialog => dialog.accept());
        await button('Cancel').click();
        await expect(main.getByText(t('Your session was cancelled.'), { exact: true })).toBeVisible();
        await page.reload();
        await expect(main.getByText(t('Cancelled by you'), { exact: true })).toBeVisible();
        await expect(button('Cancel')).toHaveCount(0);
    });

    test(`${lang}: a prescription upload can be removed when automatic parsing is unavailable`, async ({ page, request }) => {
        const { email, password } = await registerMember(request, locale);
        await page.goto('/prescriptions');
        await signIn(page, email, password);
        await expect(page).toHaveURL('/prescriptions');
        await page.waitForLoadState('domcontentloaded');
        const main = page.locator('[data-flux-main]');
        await expect(main.getByText(t('AI parsing disabled — no API key configured.'))).toBeVisible();
        const [chooser] = await Promise.all([
            page.waitForEvent('filechooser'),
            main.getByText(t('Choose file'), { exact: true }).click(),
        ]);
        const input = main.locator('input[type=file]');
        await input.evaluate(element => {
            element.addEventListener('livewire-upload-finish', () => element.dataset.uploaded = 'true', { once: true });
        });
        await chooser.setFiles({
            name: 'sample.png', mimeType: 'image/png',
            buffer: readFileSync(new URL('../../public/icon-192.png', import.meta.url)),
        });
        await expect(input).toHaveAttribute('data-uploaded', 'true');
        await main.getByRole('button', { name: t('Upload & parse'), exact: true }).click();
        await expect(main.getByText(t('AI parsing is unavailable (no API key configured). You can still add medications manually.'))).toBeVisible();
        await page.reload();
        await expect(main.getByText('sample.png', { exact: true })).toBeVisible();
        await expect(main.getByText(t('Failed'), { exact: true })).toBeVisible();
        await checkViewport(page);
        page.once('dialog', dialog => dialog.accept());
        await main.getByRole('button', { name: t('Delete') + ' sample.png', exact: true }).click();
        await expect(main.getByText(t('No prescriptions uploaded yet.'))).toBeVisible();
        await page.reload();
        await expect(main.getByText('sample.png', { exact: true })).toHaveCount(0);
    });

    test(`${lang}: a member registers, saves a goal and finds it after signing back in`, async ({ page }) => {
        const email = randomUUID() + '@example.test';
        const password = randomUUID();
        await page.goto('/dashboard');
        await expect(page).toHaveURL(/\/login$/);
        const guestLocale = locale === 'nl_BE' ? 'pt_BR' : 'nl_BE';
        const guestLang = guestLocale.replace('_', '-');
        const selector = page.getByTestId('guest-locale');
        await selector.selectOption(guestLocale);
        await expect(page.locator('html')).toHaveAttribute('lang', guestLang);
        await expect(page.getByRole('button', { name: translator(guestLocale)('Sign in'), exact: true })).toBeVisible();
        await checkViewport(page);
        await page.locator('a[href$="/register"]').click();
        await expect(page).toHaveURL('/register');
        await expect(selector).toHaveValue(guestLocale);
        await selector.selectOption(locale);
        await expect(page.locator('html')).toHaveAttribute('lang', lang);
        await expect(page.getByRole('button', { name: t('Create account'), exact: true })).toBeVisible();
        await checkViewport(page);
        await page.locator('input[autocomplete="name"]').fill('Test Member');
        await page.locator('input[type=email]').fill(email);
        for (const field of await page.locator('input[type=password]').all()) {
            await field.fill(password);
        }
        await page.locator('form[wire\\:submit="register"] button[type=submit]').click();
        await expect(page).toHaveURL(/\/dashboard$/);
        await page.waitForLoadState('domcontentloaded');
        await expect(page.locator('html')).toHaveAttribute('lang', lang);
        await expect(page.getByText(t('Hi, :name').replace(':name', 'Test Member'))).toBeVisible();
        await checkViewport(page);
        await expect.poll(() => page.evaluate(() => window.checkoutReady), { soft: true }).toBe(true);

        if (test.info().project.use.isMobile) {
            const dock = page.getByTestId('mobile-nav');
            await dock.getByTestId('quick-add').click();
            await dock.getByText(t('Add goal'), { exact: true }).click();
            await expect(page).toHaveURL('/goals?add=1');
            await expect(dock.locator('a[aria-current="page"]')).toHaveText(t('Goals'));
        } else {
            await openSection(page, 'goals', t('Goals'));
            await page.getByRole('button', { name: t('Add goal') }).click();
        }
        const target = page.getByRole('spinbutton');
        const savedGoal = locale === 'en' ? '/ 68.5 kg' : '/ 68,5 kg';
        await target.fill('68.5');
        await page.getByRole('button', { name: t('Save'), exact: true }).click();
        await expect(page.getByText(savedGoal, { exact: true })).toBeVisible();
        await openSidebar(page);
        await page.locator('[data-flux-profile]').click();
        await page.getByText(t('Sign out'), { exact: true }).click();
        await expect(page).toHaveURL(/\/login$/);
        await page.goto('/goals');
        await expect(page).toHaveURL(/\/login$/);
        await selector.selectOption(guestLocale);
        await expect(page.locator('html')).toHaveAttribute('lang', guestLang);
        await signIn(page, email, password);
        await expect(page).toHaveURL(/\/goals$/);
        await expect.poll(() => page.evaluate(() => window.checkoutReady), { soft: true }).toBe(true);
        await page.reload();
        await expect(page.locator('html')).toHaveAttribute('lang', lang);
        await expect(page.getByText(savedGoal, { exact: true })).toBeVisible();
    });

    test(`${lang}: the navigation, tracking forms, history and coach follow the profile language`, async ({ page, request }) => {
        test.slow();
        const { email, password } = await registerMember(request);
        await page.goto('/login');
        await signIn(page, email, password);
        await expect(page).toHaveURL('/dashboard');
        await openSection(page, 'profile', 'Profile', true);
        const language = page.locator('form[wire\\:submit="updateLocale"]');
        if (locale !== 'en') {
            await language.locator('select').selectOption(locale);
            await language.getByRole('button', { name: 'Save language' }).click();
        }
        await expect(page.locator('html')).toHaveAttribute('lang', lang);
        await expect(language.locator('select')).toHaveValue(locale);
        await expect(language.getByRole('button', { name: t('Save language') })).toBeVisible();
        await checkViewport(page);

        const profile = page.locator('form[wire\\:submit="save"]');
        await profile.getByText(t('I have diabetes'), { exact: true }).click();
        await profile.getByLabel(t('Diabetes type'), { exact: true }).selectOption('type_2');
        await profile.getByRole('button', { name: t('Save changes') }).click();
        await expect(page.getByText(t('Profile updated.'), { exact: true })).toBeVisible();

        await openSection(page, 'plan', t('Plan'), true);
        const main = page.locator('[data-flux-main]');
        await expect(main).toContainText(t('Plan'));
        await checkViewport(page);
        for (const [path, label, heading = label] of sections) {
            await test.step(path, async () => {
                await openSection(page, path, t(label));
                await expect(page.locator('html')).toHaveAttribute('lang', lang);
                await expect(main).toContainText(t(heading).replace(':name', 'Test Member'));
                if (path === 'measurements') {
                    const reading = main.locator('form[wire\\:submit="logGlucose"]');
                    await reading.getByLabel(t('Blood glucose'), { exact: true }).fill('115');
                    await reading.getByRole('button', { name: t('Save reading') }).click();
                    await expect(main).toContainText(t('Blood glucose reading saved.'));
                    await page.reload();
                    await expect(main).toContainText('115 mg/dL');
                }
                if (path === 'meals') {
                    await main.getByRole('button', { name: t('Add item'), exact: true }).click();
                    // The reference catalog lists Banana at 89. This entry uses the member's label.
                    await main.getByLabel(t('Food'), { exact: true }).fill('Banana');
                    await main.getByLabel(t('Grams'), { exact: true }).fill('150');
                    await main.getByLabel(t('kcal/100g'), { exact: true }).fill('88');
                    await expect(main.getByText('132 kcal', { exact: true })).toBeVisible();
                    await checkViewport(page);
                    await main.getByRole('button', { name: t('Log meal'), exact: true }).click();
                    await expect(main.getByText('Banana', { exact: true })).toBeVisible();
                    await page.reload();
                    await expect(main.getByText('132 kcal', { exact: true })).toBeVisible();
                }
                if (path === 'workouts') {
                    await main.getByRole('button', { name: t('Add exercise'), exact: true }).click();
                    await main.getByLabel(t('Exercise'), { exact: true }).selectOption({ label: t('Walking (3 mph)') });
                    await main.getByLabel(t('Minutes'), { exact: true }).fill('22');
                    await checkViewport(page);
                    await main.getByRole('button', { name: t('Log workout'), exact: true }).click();
                    await expect(main.getByText(t('Walking (3 mph)'), { exact: true })).toBeVisible();
                }
                if (path === 'history') {
                    await expect(main).toContainText(t('Walking (3 mph)'));
                    await expect(main).toContainText('132 kcal');
                    await expect(main).toContainText('Banana');
                    const all = main.getByRole('button', { name: t('All'), exact: true });
                    await all.click();
                    await expect(all).toHaveAttribute('aria-pressed', 'true');
                    await expect(main).toContainText('Banana');
                }
                if (path === 'dashboard') {
                    await expect(main.getByText('132 kcal', { exact: true }).first()).toBeVisible();
                }
                if (path === 'coach') {
                    const suggestion = main.locator('[data-coach-prompt]').first();
                    await expect(suggestion).toBeVisible();
                    const prompt = (await suggestion.innerText()).trim();
                    expect(prompt).not.toBe('');
                    await suggestion.click();
                    await expect(main.locator('textarea')).toHaveValue(prompt);
                    await main.getByRole('button', { name: t('New'), exact: true }).click();
                    await expect(main.locator('textarea')).toHaveValue('');
                }
                await checkViewport(page);
            });
        }
    });
}
