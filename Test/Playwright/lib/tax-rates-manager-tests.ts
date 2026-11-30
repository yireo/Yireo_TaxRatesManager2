import {
    test,
    expect,
    configure,
    loginAsAdmin,
    acquireLock,
    releaseLock,
    themeSlug,
    getCleanUrl,
    errors,
    warningWithText,
    openTaxRateGrid,
    createTaxRate,
    deleteTaxRate,
    getGridRate,
    openConfigSection,
    saveConfig,
} from './tax-rates-manager';

const DEFAULT_US_RATES = [
    {code: 'US-CA-*-Rate 1', region: 'California', rate: 8.25},
    {code: 'US-NY-*-Rate 1', region: 'New York', rate: 8.375},
];

/**
 * Shared test cases for Luma and Hyva, so both storefront themes are covered with the very same assertions
 */
export function defineTaxRatesManagerTests(theme: string) {
    test.describe.configure({mode: 'serial'});

    const code = (suffix: string): string => `TRM ${themeSlug(theme)} ${suffix}`;

    test.beforeEach(async function ({page}) {
        await acquireLock();
        const adminUser = await configure(page, theme);
        await loginAsAdmin(page, adminUser);
    });

    test.afterEach(async function () {
        releaseLock();
    });

    test('shows new online rates on the tax rate grid with an Add action', async function ({page}) {
        await openTaxRateGrid(page);

        const addWarning = warningWithText(page, 'is not configured in your store yet').first();
        await expect(addWarning, 'Warning about a new online rate').toBeVisible();

        const form = addWarning.locator('form.taxratesmanager-action');
        await expect(form).toHaveAttribute('method', 'post');
        await expect(form).toHaveAttribute('action', /taxratesmanager\/index\/add/);
        await expect(form.locator('input[name="form_key"]')).not.toHaveValue('');
        await expect(form.locator('input[name="country"]')).toHaveValue(/^[A-Z]{2}$/);
        await expect(form.getByRole('button', {name: 'Add'})).toBeVisible();
    });

    test('adds a new online rate via the Add action', async function ({page}) {
        await openTaxRateGrid(page);

        const addWarning = warningWithText(page, 'is not configured in your store yet').first();
        await expect(addWarning).toBeVisible();
        const text = await addWarning.locator('.msg').innerText();
        const rateCode = text.match(/A new rate "(.+)" \(/)?.[1];
        expect(rateCode, `Rate code in "${text}"`).toBeTruthy();

        try {
            await Promise.all([
                page.waitForURL(url => url.pathname.includes('/tax/rate')),
                addWarning.getByRole('button', {name: 'Add'}).click(),
            ]);
            await page.waitForLoadState('load');

            await expect(errors(page)).toHaveCount(0);
            await expect(warningWithText(page, `A new rate "${rateCode}"`)).toHaveCount(0);
            expect(await getGridRate(page, rateCode!), 'Added rate in grid').not.toBeNull();
        } finally {
            await deleteTaxRate(page, rateCode!);
        }
    });

    test('fixes an incorrect stored rate via the Fix action', async function ({page}) {
        const rateCode = code('<i>fix</i>');
        await deleteTaxRate(page, rateCode);
        await createTaxRate(page, rateCode, 'NL', 20);

        try {
            await openTaxRateGrid(page);

            const fixWarning = warningWithText(page, `Existing rate "${rateCode}" (20%) seems incorrect.`);
            await expect(fixWarning, 'Warning about the incorrect rate').toBeVisible();
            await expect(fixWarning).toContainText('Perhaps it should be 21%?');
            await expect(fixWarning.locator('.msg i'), 'Rate code is rendered as text').toHaveCount(0);

            await Promise.all([
                page.waitForURL(url => url.pathname.includes('/tax/rate')),
                fixWarning.getByRole('button', {name: 'Fix this now'}).click(),
            ]);
            await page.waitForLoadState('load');

            await expect(errors(page)).toHaveCount(0);
            await expect(warningWithText(page, `Existing rate "${rateCode}"`)).toHaveCount(0);
            expect(await getGridRate(page, rateCode)).toMatch(/^21(\.0+)?$/);
        } finally {
            await deleteTaxRate(page, rateCode);
        }
    });

    test('suggests the closest online rate for a reduced stored rate', async function ({page}) {
        const rateCode = code('reduced');
        await deleteTaxRate(page, rateCode);
        await createTaxRate(page, rateCode, 'NL', 6);

        try {
            await openTaxRateGrid(page);

            const fixWarning = warningWithText(page, `Existing rate "${rateCode}" (6%) seems incorrect.`);
            await expect(fixWarning).toContainText('Perhaps it should be 9%?');
        } finally {
            await deleteTaxRate(page, rateCode);
        }
    });

    test('does not delete rates with a GET request to the clean action', async function ({page}) {
        const rateCode = code('get');
        await deleteTaxRate(page, rateCode);
        await createTaxRate(page, rateCode, 'NL', 21);

        try {
            const response = await page.request.get(await getCleanUrl(page), {maxRedirects: 0});
            expect(response.status(), 'GET is not handled by the clean action').not.toBe(302);
            expect(await getGridRate(page, rateCode)).not.toBeNull();
        } finally {
            await deleteTaxRate(page, rateCode);
        }
    });

    test('cleans all existing rates after confirmation', async function ({page}) {
        const rateCode = code('clean');
        await deleteTaxRate(page, rateCode);
        await createTaxRate(page, rateCode, 'NL', 21);

        try {
            await openTaxRateGrid(page);
            const cleanButton = page.getByRole('button', {name: 'Clean Existing Rates'});
            await expect(cleanButton).toBeVisible();

            await cleanButton.click();
            const modal = page.locator('.modal-popup._show');
            await expect(modal).toContainText('Are you sure you want to delete all existing tax rates?');
            await modal.locator('.action-dismiss').click();
            await expect(modal).toHaveCount(0);
            expect(await getGridRate(page, rateCode), 'Rate after cancelling').not.toBeNull();

            await openTaxRateGrid(page);
            await cleanButton.click();
            await Promise.all([
                page.waitForURL(url => url.pathname.includes('/tax/rate')),
                page.locator('.modal-popup._show .action-accept').click(),
            ]);
            await page.waitForLoadState('load');

            await expect(errors(page)).toHaveCount(0);
            await expect(page.locator('table.data-grid tbody tr.data-grid-tr-no-data, .empty-text').first())
                .toBeVisible();
            await expect(warningWithText(page, 'No stored rates found')).toBeVisible();
        } finally {
            for (const usRate of DEFAULT_US_RATES) {
                if (await getGridRate(page, usRate.code) === null) {
                    await createTaxRate(page, usRate.code, 'US', usRate.rate, usRate.region);
                }
            }
            await deleteTaxRate(page, rateCode);
        }
    });

    test('shows the configuration section with feed sources', async function ({page}) {
        await openConfigSection(page);

        await expect(page.locator('.yireo-funding')).toBeVisible();
        await expect(page.locator('#taxratesmanager_settings_feed_source option[value="tax_rates_eu.csv"]'))
            .toHaveCount(1);
    });

    const invalidValues = [
        {field: 'email', value: 'foo', error: 'The email address "foo" is invalid'},
        {field: 'alternative_feed_source', value: 'http://example.com/feed.csv', error: 'is not a valid https:// URL'},
        {
            field: 'alternative_feed_source',
            value: 'https://127.0.0.1/feed.csv',
            error: 'resolves to a private or reserved IP address',
        },
        {field: 'cron_schedule', value: '99 * * * *', error: 'Invalid cron schedule "99 * * * *"'},
    ];

    for (const {field, value, error} of invalidValues) {
        test(`rejects the invalid ${field} value "${value}"`, async function ({page}) {
            await openConfigSection(page);
            const input = page.locator(`#taxratesmanager_settings_${field}`);
            const originalValue = await input.inputValue();

            await input.fill(value);
            await saveConfig(page);

            await expect(errors(page)).toContainText(error);

            await openConfigSection(page);
            await expect(page.locator(`#taxratesmanager_settings_${field}`)).toHaveValue(originalValue);
        });
    }
}
