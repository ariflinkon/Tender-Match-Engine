import { execFileSync } from 'node:child_process';
import { chromium, expect, type Page, test } from '@playwright/test';
import axe from 'axe-core';

const port = Number(process.env.E2E_PORT ?? 8123);
const artisan = (code: string) => execFileSync('php', ['artisan', 'tinker', '--execute', code], { encoding: 'utf8' });

/** Synthetic data sheet text. Real tender documents are never kept in the repository. */
const SHEET = `
    <h1>Tender Data Sheet</h1><p>e-PW2A</p>
    <p>ITT 13.1(a) The minimum number of years of general experience of the Tenderer shall be 5 (five) years.</p>
    <p>ITT 13.1(b) at least 1 (one) number of contract of similar nature with a value of Tk 1,20,00,000 within the last 5 years.</p>
    <p>ITT 14.1(a) The required average annual construction turnover shall be greater than Tk 2.00 crore.</p>
    <p>ITT 14.1(b) The minimum amount of liquid assets or working capital or credit facilities shall be Tk 65 lakh.</p>
    <p>ITT 14.1(c) The minimum Tender Capacity shall be Tk 1.80 crore.</p>
    <p>ITT 15.1 Project Engineer, 1 person, 5 years.</p>
    <p>ITT 16.1 Concrete mixer machine, 2 numbers.</p>`;

async function makePdf(kind: 'text' | 'scan'): Promise<Buffer> {
    const browser = await chromium.launch();
    const page = await browser.newPage({ viewport: { width: 800, height: 1100 }, deviceScaleFactor: 2 });
    await page.setContent(`<body style="font: 18px/1.7 'Liberation Sans', sans-serif; background: #fff">${SHEET}</body>`);
    if (kind === 'scan') {
        const image = (await page.screenshot()).toString('base64');
        await page.setContent(`<body style="margin:0"><img style="width:100%" src="data:image/png;base64,${image}"></body>`);
    } else {
        await page.setContent(
            `<body style="font: 16px/1.6 sans-serif"><p>Invitation for Tender. This first page only names the work and the office that is buying it.</p><div style="break-before: page">${SHEET}</div></body>`,
        );
    }
    const pdf = await page.pdf({ format: 'A4' });
    await browser.close();

    return pdf;
}

// 422 is a form error, 409 is how Inertia sends the browser to a payment page, and the last one is Tesseract's own harmless warning.
/** Nothing may be wider than the screen, and the console must stay clean. */
function watch(page: Page): string[] {
    const problems: string[] = [];
    page.on(
        'console',
        (message) => message.type() === 'error' && !/ (409|422) |Parameter not found/.test(message.text()) && problems.push(message.text()),
    );
    page.on('pageerror', (error) => problems.push(error.message));

    return problems;
}
const fits = async (page: Page) =>
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(0);

const shot = (page: Page, info: { project: { name: string } }, name: string) =>
    page.screenshot({ path: `storage/e2e-results/${info.project.name}-${name || 'home'}.png`, fullPage: true });

/** Serious accessibility faults, colour contrast included. */
async function accessible(page: Page) {
    await page.evaluate(axe.source);
    const faults = await page.evaluate(async () => {
        const result = await (window as unknown as { axe: typeof axe }).axe.run(document, { runOnly: ['wcag2a', 'wcag2aa'] });

        return result.violations.flatMap((rule) =>
            rule.nodes.map((node) => `${rule.id}: ${node.html.slice(0, 160)} ${node.any[0]?.message ?? ''}`),
        );
    });
    expect.soft(faults, page.url()).toEqual([]);
}

async function openSection(page: Page, id: string) {
    const section = page.locator(`details#${id}`);
    if (!(await section.evaluate((node: HTMLDetailsElement) => node.open))) {
        await section.locator('summary').click();
    }

    return section;
}

test('a contractor starts with three answers, fills the profile, finds a tender and analyses its document', async ({ page }, info) => {
    test.setTimeout(180_000);
    const problems = watch(page);

    await comeIn(page, `new-${info.project.name}`);
    await expect(page.getByRole('heading', { level: 1 })).toContainText('তিনটি তথ্য দিন');
    await fits(page);
    await accessible(page);
    await page.getByLabel('ট্রেড লাইসেন্সে যেমন আছে').fill('উদাহরণ কনস্ট্রাকশন');
    await page.getByText('রাস্তা ও পেভমেন্ট').click();
    await page.getByText('সেতু ও কালভার্ট').click();
    await page.getByLabel('জেলা খুঁজুন').fill('ঢাকা');
    await page.getByText('ঢাকা', { exact: true }).click();
    await expect(page.getByText('১টি জেলা বাছাই করা')).toBeVisible();
    await shot(page, info, 'start');
    await page.getByRole('button', { name: 'আমার টেন্ডার দেখান' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('খোলা টেন্ডার মেলে');
    await fits(page);

    await page.goto('profile');
    const identity = await openSection(page, 'identity');
    await identity.getByLabel('প্রতিষ্ঠানের ধরন').selectOption('proprietorship');
    await identity.getByLabel('ব্যবসা শুরুর তারিখ').fill('2015-01-10');
    await identity.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
    await expect(identity.getByText('সংরক্ষণ হয়েছে')).toBeVisible();

    const preferences = await openSection(page, 'preferences');
    await expect(preferences.getByLabel('রাস্তা ও পেভমেন্ট')).toBeChecked();
    await preferences.getByLabel('জমা দিতে অন্তত কত দিন চাই').fill('5');
    await preferences.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
    await expect(preferences.getByText('সংরক্ষণ হয়েছে')).toBeVisible();

    const add = async (section: string, button: string, fill: () => Promise<void>) => {
        await (await openSection(page, section)).getByRole('button', { name: button }).click();
        await fill();
        await page.getByRole('dialog').getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
        await expect(page.getByRole('dialog')).toBeHidden();
    };
    const dialog = page.getByRole('dialog');
    await add('contracts', 'শেষ করা কাজ যোগ করুন', async () => {
        await dialog.getByLabel('কাজের নাম').fill('ইউনিয়ন সড়ক নির্মাণ');
        await dialog.getByLabel('রাস্তা ও পেভমেন্ট').check();
        await dialog.getByLabel('চুক্তিমূল্য').fill('১.৭৫ কোটি');
        await expect(dialog.getByText('পড়া হলো: ৳১,৭৫,০০,০০০ (৳১.৭৫ কোটি)')).toBeVisible();
        await dialog.getByLabel('কাজ শেষের তারিখ').fill('2025-02-01');
        await dialog.getByRole('group', { name: 'সরকারি কাজ?' }).getByLabel('হ্যাঁ').check();
        await dialog.getByLabel('আপনার ভূমিকা').selectOption('prime');
        await dialog.getByRole('group', { name: 'সমাপ্তির সনদ আছে?' }).getByLabel('হ্যাঁ').check();
    });
    await add('turnovers', 'এক বছরের টার্নওভার যোগ করুন', async () => {
        await dialog.getByLabel('অর্থবছর').selectOption({ index: 1 });
        await dialog.getByLabel('সরকারি কাজ থেকে টার্নওভার').fill('2.6 crore');
    });
    await add('liquidity', 'নগদ বা ঋণসীমা যোগ করুন', async () => {
        await dialog.getByLabel('ধরন').selectOption('cash');
        await dialog.getByLabel('টাকার পরিমাণ').fill('40 লাখ');
    });
    const best = await openSection(page, 'best_year');
    await best.getByLabel(/এক বছরে সবচেয়ে বেশি/).fill('3 কোটি');
    await best.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
    await expect(best.getByText('সংরক্ষণ হয়েছে')).toBeVisible();
    await fits(page);

    // List and tender
    await page.goto('dashboard');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('খোলা টেন্ডার মেলে');
    await fits(page);
    await page.goto('tenders');
    await fits(page);
    await page.getByRole('link', { name: 'উদাহরণ: উপজেলা সড়কে RCC রাস্তা নির্মাণ' }).click();
    await expect(page.getByText('এটি সিদ্ধান্ত সহায়ক বিশ্লেষণ। চূড়ান্ত যোগ্যতা নির্ধারণ করে ক্রয়কারী প্রতিষ্ঠান।')).toBeVisible();
    await expect(page.getByText('সম্ভাব্য শর্ত').first()).toBeVisible();
    await expect(page.getByText('বিজ্ঞপ্তিতে লেখা শর্ত').first()).toBeVisible();
    await fits(page);
    await shot(page, info, 'tender');
    await page.getByRole('button', { name: 'নজরে রাখুন' }).click();
    await expect(page.getByRole('button', { name: 'নজরে আছে' })).toBeVisible();
    await page.getByRole('button', { name: 'আমার কাজের তালিকা বানান' }).click();
    await expect(page).toHaveURL(/pipeline\/\d+/);
    await expect(page.getByText('চূড়ান্ত জমা দিন')).toBeVisible();
    await fits(page);
    await page.goBack();

    // Document, read in the browser
    await page.getByRole('link', { name: 'ডকুমেন্ট দিয়ে নিশ্চিত হোন' }).click();
    const uploads: string[] = [];
    page.on('request', (request) => request.method() === 'POST' && uploads.push(request.postData() ?? ''));
    await page
        .locator('input[type=file]')
        .setInputFiles({ name: 'tender.pdf', mimeType: 'application/pdf', buffer: await makePdf('text') });
    await expect(page.getByLabel(/কোন পাতায় Tender Data Sheet/)).toHaveValue('২');
    await page.getByRole('button', { name: /পাতা থেকে শর্ত পড়ুন/ }).click();
    await expect(page.getByRole('heading', { name: 'শর্তগুলো মিলিয়ে নিন' })).toBeVisible();
    expect(uploads.join()).not.toContain('Invitation for Tender');
    expect(uploads.join()).not.toContain('%PDF');
    await expect(page.getByRole('textbox', { name: 'শর্ত' }).nth(3)).toHaveValue('2,00,00,000');
    await fits(page);
    for (const box of await page.getByLabel('আমি মিলিয়ে দেখেছি').all()) {
        await box.check();
    }
    await page.getByRole('group', { name: 'এই জনবল কি আছে?' }).getByLabel('হ্যাঁ').check();
    await page.getByRole('group', { name: 'এই যন্ত্রপাতি কি আছে?' }).getByLabel('হ্যাঁ').check();
    // The sheet names no papers, so the reader says so.
    await page.getByLabel('উল্লেখ নেই').last().check();
    await page.getByRole('button', { name: 'ফলাফল দেখুন' }).click();
    const result = page.locator('#result');
    await expect(result.getByText('ঘাটতি আছে, পূরণের উপায় আছে')).toBeVisible();
    await expect(result.getByText('ঘাটতি ৳২৫ লাখ')).toBeVisible();
    await expect(result.getByText(/ঋণ প্রতিশ্রুতির চিঠি/)).toBeVisible();
    await fits(page);

    // The calendar address
    await page.goto('pipeline');
    await page.getByRole('button', { name: 'ক্যালেন্ডার যুক্ত করুন' }).click();
    const calendar = await page.getByLabel('ক্যালেন্ডারের ঠিকানা').inputValue();
    const file = await (await page.request.get(calendar)).text();
    expect(file).toContain('BEGIN:VEVENT');

    await page.goto('dashboard');
    await shot(page, info, 'dashboard');
    // The other pages open without errors and fit the screen
    for (const path of [
        'pipeline',
        'alerts',
        'documents',
        'capacity',
        'team',
        'settings/account',
        'settings/alerts',
        'plan',
        'companies/new',
        'tenders?scope=all',
        'tenders?scope=closed',
    ]) {
        await page.goto(path);
        await expect(page.locator('h1')).toBeVisible();
        await fits(page);
        await shot(page, info, path.replace(/\W+/g, '-'));
    }
    expect(problems).toEqual([]);
});

test('a scanned page is read with OCR on the device', async ({ page }, info) => {
    test.skip(info.project.name === 'phone', 'One size is enough for the OCR engine.');
    test.setTimeout(240_000);
    const problems = watch(page);
    await signIn(page, info.project.name);
    const outside: string[] = [];
    page.on(
        'request',
        (request) =>
            !request.url().startsWith(`http://127.0.0.1:${port}`) &&
            !request.url().startsWith('blob:') &&
            !request.url().startsWith('data:') &&
            outside.push(request.url()),
    );
    await page.goto('tenders?scope=all');
    await page.getByRole('link', { name: /RCC box culvert/ }).click();
    await page.getByRole('link', { name: 'ডকুমেন্ট দিয়ে নিশ্চিত হোন' }).click();
    await page.locator('input[type=file]').setInputFiles({ name: 'scan.pdf', mimeType: 'application/pdf', buffer: await makePdf('scan') });
    await page.getByLabel(/কোন পাতায় Tender Data Sheet/).fill('1');
    await page.getByRole('button', { name: /স্ক্যান পড়ে শর্ত বের করুন/ }).click();
    await expect(page.getByText('স্ক্যান থেকে পড়া')).toBeVisible({ timeout: 200_000 });
    await expect(page.getByText(/liquid assets/)).toBeVisible();
    expect(outside).toEqual([]);
    expect(problems).toEqual([]);
});

test('English and dark colours are kept', async ({ page }, info) => {
    await signIn(page, info.project.name);
    await page.goto('tenders?scope=all');
    await page.getByRole('link', { name: /RCC box culvert/ }).click();
    await expect(page.getByRole('heading', { name: 'জমা দেওয়ার ধাপ' })).toBeVisible();
    if (info.project.name === 'phone') {
        await page.getByRole('button', { name: 'আরও' }).click();
    }
    await page.getByRole('button', { name: 'English' }).last().click();
    await expect(page.getByRole('heading', { name: 'Steps to submit' })).toBeVisible();
    await page.reload();
    await page.getByRole('button', { name: 'Use dark colours' }).filter({ visible: true }).click();
    await page.reload();
    await expect(page.locator('html')).toHaveClass(/dark/);
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.getByText('এটি সিদ্ধান্ত সহায়ক বিশ্লেষণ।')).toBeVisible();
    await shot(page, info, 'english-dark');
});

for (const theme of ['light', 'dark'] as const) {
    test(`pages are readable in ${theme} colours`, async ({ page }, info) => {
        await signIn(page, `${info.project.name}-${theme}`);
        await page.goto('dashboard');
        if (theme === 'dark') {
            await page.getByRole('button', { name: 'গাঢ় রঙে দেখুন' }).filter({ visible: true }).click();
        }
        for (const path of [
            'preview',
            'dashboard',
            'tenders?scope=all',
            'profile',
            'plan',
            'alerts',
            'pipeline',
            'capacity',
            'settings/alerts',
            'settings/account',
            'documents',
        ]) {
            await page.goto(path);
            await expect(page.locator('h1')).toBeVisible();
            await accessible(page);
            await shot(page, info, `${theme}-${path.replace(/\W+/g, '-')}`);
        }
        await page.goto('tenders?scope=all');
        await page.getByRole('link', { name: /RCC box culvert/ }).click();
        await expect(page.getByText('প্রাথমিক ফল')).toBeVisible();
        await accessible(page);
        await shot(page, info, `${theme}-tender`);
    });
}

test('an admin signs in with a code and opens every page', async ({ page }, info) => {
    const problems = watch(page);
    await signIn(page, `customer-${info.project.name}`);
    await page.goto('tenders?scope=all');
    await page.getByRole('link', { name: /RCC box culvert/ }).click();
    await page.getByRole('button', { name: 'ভুল মনে হচ্ছে? জানান' }).click();
    await page.getByLabel('কী ভুল মনে হচ্ছে?').fill('কাজের ধরন মিলছে না');
    await page.getByRole('dialog').getByRole('button').last().click();
    await expect(page.getByRole('dialog')).toBeHidden();

    const id = await account({ name: `admin-${info.project.name}`, admin: true });
    await page.goto('admin');
    await expect(page).toHaveURL(/admin\/login/);
    await expect(page.getByAltText('কোড অ্যাপের জন্য QR')).toBeVisible();
    await accessible(page);
    await page
        .getByLabel('ফোনের ৬ সংখ্যার কোড')
        .fill(
            artisan(
                `echo app(PragmaRX\\Google2FA\\Google2FA::class)->getCurrentOtp(decrypt(App\\Models\\User::where('geckox_id', ${id})->sole()->two_factor_secret));`,
            ).trim(),
        );
    await page.getByRole('button', { name: 'খুলুন' }).click();
    await expect(page).toHaveURL(/admin$/);
    for (const path of ['', '/collector', '/quality', '/rules', '/matches', '/customers', '/content', '/security']) {
        await page.goto(`admin${path}`);
        await expect(page.locator('h1')).toBeVisible();
        await fits(page);
        await accessible(page);
        if (path === '/matches' || path === '/customers') {
            const first = page.locator(`main a[href*="/admin${path}/"]`).first();
            await first.click();
            await expect(page).toHaveURL(new RegExp(`admin${path}/\\d+`));
            await expect(page.locator('h1')).toBeVisible();
            await fits(page);
            await accessible(page);
        }
        await page.screenshot({ path: `storage/e2e-results/admin-${info.project.name}${path.replace('/', '-')}.png`, fullPage: true });
    }
    // Collecting starts switched off until a person turns it on.
    await page.goto('admin/collector');
    await expect(page.getByRole('main')).toContainText('থামানো');
    expect(problems).toEqual([]);
});

let last = Date.now() % 1_000_000_000;

/** Tells the stand-in for geckox.net who signs in next. */
async function account({ name, admin = false, plan = true }: { name: string; admin?: boolean; plan?: boolean }): Promise<number> {
    const id = ++last;
    const now = Math.floor(Date.now() / 1000);
    await fetch(`http://127.0.0.1:${port + 1}/test/account`, {
        method: 'POST',
        body: JSON.stringify({
            user: {
                id,
                name: 'পরীক্ষা ব্যবহারকারী',
                email: `${name}-${id}@example.com`,
                email_verified: false,
                phone: null,
                company: null,
                locale: 'bn',
                admin,
            },
            access: plan ? { license: 'LIC-1', plan: 'pro', trial: true, starts_at: now, ends_at: now + 7 * 86_400, active: true } : null,
        }),
    });

    return id;
}

async function comeIn(page: Page, name: string): Promise<number> {
    const id = await account({ name });
    // The main site on the same domain sets its own cookie of this name, which must not break our forms.
    await page.context().addCookies([{ name: 'XSRF-TOKEN', value: 'from-the-main-site', domain: '127.0.0.1', path: '/' }]);
    await page.goto('login');

    return id;
}

/** Signs in and has a company ready, for tests that are not about starting. */
async function signIn(page: Page, name: string) {
    const id = await comeIn(page, name);
    artisan(`
        $user = App\\Models\\User::where('geckox_id', ${id})->sole();
        $company = App\\Modules\\Companies\\Models\\Company::create(['name' => 'উদাহরণ কনস্ট্রাকশন']);
        $company->users()->attach($user, ['role' => 'owner']);
        $company->profile()->create([]);
        $user->update(['current_company_id' => $company->id]);
        app(App\\Modules\\Site\\Entitlements::class)->apply($company, $user->access);
    `);
    await page.goto('dashboard');
    await expect(page).toHaveURL(/dashboard/);
}

test('someone without a package sees the open facts and the way to a package', async ({ page }, info) => {
    await signIn(page, `ended-${info.project.name}`);
    artisan(`App\\Modules\\Billing\\Models\\Subscription::query()->latest('id')->first()->update(['ends_at' => now()->subDays(9)]);`);
    await page.goto('tenders?scope=all');
    await page.getByRole('link', { name: /RCC box culvert/ }).click();
    await expect(page.getByRole('heading', { name: 'পুরো তথ্য দেখতে প্যাকেজ চালু করুন' })).toBeVisible();
    await fits(page);
    await accessible(page);
    await shot(page, info, 'locked');
});

test('leaving the panel ends on the main site', async ({ page }, info) => {
    await signIn(page, `leaving-${info.project.name}`);
    if (info.project.name === 'phone') {
        await page.getByRole('button', { name: 'আরও' }).click();
    } else {
        await page.locator('header details summary').click();
    }
    await page.getByRole('button', { name: 'লগআউট' }).filter({ visible: true }).click();
    await expect(page).toHaveURL(/tools\/geckox-tender\/close/);
});
