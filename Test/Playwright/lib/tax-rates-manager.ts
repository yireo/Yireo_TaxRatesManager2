import {test, expect, Locator, Page} from '@playwright/test';
import {mkdirSync, rmSync, statSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

const env = (name: string): string => (process.env[name] ?? '').trim();

export const adminPath = (): string => env('ADMIN_PATH').replace(/^\/+|\/+$/g, '') || 'admin';

export const adminUrl = (path: string): string => `/${adminPath()}/${path.replace(/^\/+/, '')}`;

export const ADMIN_RESOURCES = [
    'Magento_Backend::admin',
    'Magento_Backend::dashboard',
    'Magento_Backend::stores',
    'Magento_Tax::manage_tax',
    'Yireo_TaxRatesManager2::index',
    'Yireo_TaxRatesManager2::clean',
    'Magento_Backend::stores_settings',
    'Magento_Config::config',
    'Yireo_TaxRatesManager2::config_yireo_taxratesmanager2',
];

export type AdminUser = {username: string, password: string, email: string, firstname: string, lastname: string};

export const themeSlug = (theme: string): string => theme.replace(/[^a-z0-9]+/gi, '_').toLowerCase();

function getAdminUser(theme: string): AdminUser {
    const slug = themeSlug(theme);
    return {
        username: `taxratesmanager_${slug}`,
        password: env('TAX_RATES_MANAGER_ADMIN_PASSWORD') || 'P@ssw0rd1234x',
        email: `taxratesmanager_${slug}@example.com`,
        firstname: 'TaxRatesManager',
        lastname: slug,
    };
}

/**
 * Configure the theme, a dedicated admin user per theme and the module defaults
 *
 * The Loki_FunctionalTests configure endpoint resets the theme to Magento/luma when `theme` is missing,
 * so the theme is passed with every call.
 */
export async function configure(page: Page, theme: string): Promise<AdminUser> {
    const adminUser = getAdminUser(theme);
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + env('TEST_TOKEN'), {
        form: {
            config: JSON.stringify({
                theme,
                adminUser: {...adminUser, resources: ADMIN_RESOURCES},
                config: {
                    'taxratesmanager/settings/fix_automatically_in_backend': 0,
                    'taxratesmanager/settings/feed_source': 'tax_rates_eu.csv',
                    'taxratesmanager/settings/update_name': 0,
                    'taxratesmanager/settings/cache': 1,
                },
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    expect(data.error, 'Configure error').toBeFalsy();

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
    expect(data.result?.adminUser?.[0]?.errors ?? [], 'Configure admin user errors').toEqual([]);

    return adminUser;
}

export async function loginAsAdmin(page: Page, adminUser: AdminUser) {
    await page.goto(adminUrl(''));

    const usernameField = page.locator('#username');
    if (await usernameField.count() === 0) {
        return;
    }

    await usernameField.fill(adminUser.username);
    await page.locator('#login').fill(adminUser.password);
    await page.locator('.action-login').click();
    await expect(page.locator('#login'), 'Admin login failed').toHaveCount(0);
}

const lockDir = join(tmpdir(), 'yireo-taxratesmanager2-playwright.lock');
const staleLockMs = 300000;

/**
 * Tax rates are shared by all tests, so Luma and Hyva tests running in different workers must never overlap
 */
export async function acquireLock(): Promise<void> {
    const deadline = Date.now() + 600000;
    while (true) {
        try {
            mkdirSync(lockDir);
            return;
        } catch (error: any) {
            if (error.code !== 'EEXIST') {
                throw error;
            }
        }

        try {
            if (Date.now() - statSync(lockDir).mtimeMs > staleLockMs) {
                rmSync(lockDir, {recursive: true, force: true});
                continue;
            }
        } catch (error) {
            continue;
        }

        if (Date.now() > deadline) {
            throw new Error(`Could not acquire lock ${lockDir}`);
        }

        await new Promise(resolve => setTimeout(resolve, 250));
    }
}

export function releaseLock(): void {
    rmSync(lockDir, {recursive: true, force: true});
}

export const messages = (page: Page): Locator => page.locator('#messages');

export const warnings = (page: Page): Locator => page.locator('#messages .message-warning');

export const errors = (page: Page): Locator => page.locator('#messages .message-error');

/**
 * Follow a link rendered by Magento itself, so that this works with "Add Secret Key to URLs" enabled
 */
export async function followAdminLink(page: Page, hrefFragment: string) {
    if (!page.url().includes('/' + adminPath() + '/')) {
        await page.goto(adminUrl(''));
    }

    const link = page.locator(`a[href*="${hrefFragment}"]`).first();
    await expect(link, `Admin link to ${hrefFragment}`).toBeAttached();
    await page.goto((await link.getAttribute('href'))!);
}

/**
 * Open the tax rate grid, which triggers the check of the stored rates against the online feed
 */
export async function openTaxRateGrid(page: Page) {
    await followAdminLink(page, '/tax/rate/');
    await expect(page.locator('.page-title'), 'Tax rate grid').toHaveText('Tax Zones and Rates');
}

/**
 * Return the URL of the clean action, by confirming the "Clean Existing Rates" button and aborting its POST request
 */
export async function getCleanUrl(page: Page): Promise<string> {
    await openTaxRateGrid(page);

    let cleanUrl = '';
    await page.route(url => url.pathname.includes('/taxratesmanager/index/clean'), async route => {
        cleanUrl = route.request().url();
        expect(route.request().method()).toBe('POST');
        await route.abort();
    }, {times: 1});

    await page.getByRole('button', {name: 'Clean Existing Rates'}).click();
    await page.locator('.modal-popup._show .action-accept').click();
    await expect.poll(() => cleanUrl, 'Clean URL').toContain('taxratesmanager/index/clean');

    return cleanUrl;
}

/**
 * Click the admin save button once its button widget and the form widget it targets are initialized,
 * because a click before that is silently ignored
 */
async function clickSaveButton(page: Page) {
    await page.waitForFunction(() => {
        const requireJs = (window as any).require;
        if (typeof requireJs !== 'function' || !requireJs.defined('jquery')) {
            return false;
        }

        const $ = requireJs('jquery');
        const button = $('#save').data('ui-button');
        return !!button && !!$(button.options.target).data('mage-form');
    });
    await page.locator('#save').click();
}

export function warningWithText(page: Page, text: string): Locator {
    return warnings(page).filter({hasText: text});
}

/**
 * Create a tax rate via the regular Magento admin form
 */
export async function createTaxRate(page: Page, code: string, countryId: string, rate: number, region?: string) {
    await openTaxRateGrid(page);
    await Promise.all([
        page.waitForURL(url => url.pathname.includes('/tax/rate/add')),
        page.getByRole('button', {name: 'Add New Tax Rate'}).click(),
    ]);
    await page.locator('#code').fill(code);
    await page.locator('#tax_country_id').selectOption(countryId);
    if (region) {
        await page.locator('#tax_region_id').selectOption({label: region});
    }
    await page.locator('#tax_postcode').fill('*');
    await page.locator('#rate').fill(String(rate));
    await Promise.all([
        page.waitForURL(url => !url.pathname.includes('/tax/rate/add')),
        clickSaveButton(page),
    ]);
    await expect(errors(page), 'Tax rate save errors').toHaveCount(0);
}

/**
 * Return the rate percentage that the grid shows for the given code, or null when there is no such rate
 */
export async function getGridRate(page: Page, code: string): Promise<string | null> {
    const row = await findGridRow(page, code);
    if (!row) {
        return null;
    }

    return (await row.locator('td').last().innerText()).trim();
}

/**
 * Filter the tax rate grid by code, retrying the Enter key in case the grid script was not initialized yet
 */
async function findGridRow(page: Page, code: string): Promise<Locator | null> {
    await openTaxRateGrid(page);
    const filter = page.locator('input[name="code"]').first();
    await filter.fill(code);

    await expect(async () => {
        await filter.press('Enter');
        await page.waitForURL(url => url.pathname.includes('/filter/'), {timeout: 5000});
    }, 'Grid filter is applied').toPass({timeout: 30000});
    await page.waitForLoadState('load');

    const row = page.locator('table.data-grid tbody tr').filter({hasText: code});
    if (await row.count() === 0) {
        return null;
    }

    return row.first();
}

/**
 * Delete a tax rate via the regular Magento admin form, when it exists
 */
export async function deleteTaxRate(page: Page, code: string) {
    const row = await findGridRow(page, code);
    if (!row) {
        return;
    }

    await Promise.all([
        page.waitForURL(url => url.pathname.includes('/tax/rate/edit')),
        row.click(),
    ]);

    await page.locator('#delete').click();
    await Promise.all([
        page.waitForURL(url => !url.pathname.includes('/tax/rate/edit')),
        page.locator('.modal-popup._show .action-accept').click(),
    ]);
}

/**
 * Open the module configuration section and expand its settings group
 */
export async function openConfigSection(page: Page) {
    await followAdminLink(page, '/admin/system_config/');
    await followAdminLink(page, '/section/taxratesmanager/');

    const field = page.locator('#taxratesmanager_settings_email');
    await expect(field, 'Config field').toBeAttached();
    if (!await field.isVisible()) {
        await page.locator('#taxratesmanager_settings-head').click();
    }
    await expect(field).toBeVisible();
}

/**
 * Save the configuration and wait for the page that the save action redirects to
 */
export async function saveConfig(page: Page) {
    await Promise.all([
        page.waitForResponse(response => response.url().includes('/system_config/save')),
        clickSaveButton(page),
    ]);
    await page.waitForLoadState('load');
}

export {test, expect};
