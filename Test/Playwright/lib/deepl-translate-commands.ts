import {test, expect, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';

export type Theme = 'luma' | 'hyva';

export const PRODUCT_SKU = 'yireo-deepl-translate-shirt';
export const PRODUCT_NAME = 'DeepL Test Shirt';
export const PRODUCT_DESCRIPTION = '<p>A <strong>comfortable</strong> shirt for every day</p>';
const PRODUCT_PATH = `/${PRODUCT_SKU}.html`;

const env = (name: string): string => (process.env[name] ?? '').trim();

export const deeplApiKey = (): string => env('DEEPL_API_KEY');

export const uniqueStoreCode = (): string =>
    `deepl_${Date.now().toString(36)}${Math.floor(Math.random() * 1000)}`;

/**
 * Run bin/magento: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
export function runMagento(args: string[]): { status: number, output: string } {
    const magentoRoot = process.env.MAGENTO_ROOT || '/tmp/magento';
    const phpContainer = (process.env.PHP_CONTAINER ?? '').trim();
    const magentoArgs = ['-d', 'memory_limit=-1', magentoRoot + '/bin/magento', ...args, '--no-ansi'];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot, phpContainer, 'php', ...magentoArgs], {encoding: 'utf8'})
        : spawnSync('php', magentoArgs, {encoding: 'utf8', cwd: magentoRoot});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, output: (result.stdout ?? '') + (result.stderr ?? '')};
}

export function runMagentoSuccessfully(args: string[]): string {
    const result = runMagento(args);
    expect(result.status, result.output).toBe(0);

    return result.output;
}

export function cleanCaches() {
    runMagentoSuccessfully(['cache:clean', 'config', 'full_page', 'layout', 'block_html']);
}

/**
 * The API key uses an encrypted backend model, so it is saved via config:set instead of the configure endpoint
 */
export function setApiKey(apiKey: string) {
    runMagentoSuccessfully(['config:set', 'yireo_deepl_translate/general/api_key', apiKey]);
}

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint falls back to Magento/luma whenever `theme` is missing, so a Hyva run must pass it every time
 */
export async function configureStore(page: Page, theme: Theme, payload: Record<string, any> = {}) {
    const requestData = theme === 'hyva' ? {...payload, theme: HYVA_THEME} : payload;
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + env('TEST_TOKEN'), {
        form: {config: JSON.stringify(requestData)},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    const errors: string[] = [
        ...(data.error ? [String(data.error)] : []),
        ...(data.result?.theme?.errors ?? []),
        ...(data.result?.storeViews?.errors ?? []),
        ...(data.result?.product?.errors ?? []),
        ...(data.result?.adminUser?.[0]?.errors ?? []),
    ];
    if (theme === 'hyva') {
        test.skip(errors.some(error => error.includes(`Theme "${HYVA_THEME}" not found`)), `Hyvä theme "${HYVA_THEME}" is not installed`);
    }

    if (errors.length > 0) {
        throw new Error('Configure error: ' + errors.join(', '));
    }
}

/**
 * Create a German store view next to the default English store view, plus a product with HTML in its description
 */
export async function setupTranslationTarget(page: Page, theme: Theme, storeCode: string, config: Record<string, any> = {}) {
    await configureStore(page, theme, {
        storeViews: [{code: storeCode, name: 'DeepL German'}],
        product: {sku: PRODUCT_SKU, name: PRODUCT_NAME, description: PRODUCT_DESCRIPTION},
        config: {
            'yireo_deepl_translate/general/enabled': 1,
            'yireo_deepl_translate/product/attributes': 'name,description',
            'yireo_deepl_translate/cms_page/fields': 'title,content',
            ...config,
        },
    });

    runMagentoSuccessfully(['config:set', '--scope=stores', '--scope-code=' + storeCode, 'general/locale/code', 'de_DE']);
    cleanCaches();
}

export async function removeStoreView(page: Page, theme: Theme, storeCode: string) {
    await configureStore(page, theme, {removeStoreViews: [storeCode]});
}

/**
 * The store view is always passed explicitly, because the store cookie of an earlier request might point elsewhere
 */
export async function gotoStoreView(page: Page, path: string, storeCode: string) {
    const response = await page.goto(`${path}?___store=${storeCode}`);
    expect(response?.status(), `Status of ${path} in store view ${storeCode}`).toBe(200);
}

export async function getProductId(page: Page): Promise<string> {
    await gotoStoreView(page, PRODUCT_PATH, 'default');
    const productId = await page.locator('input[name="product"]').first().inputValue();
    expect(productId, 'Product ID on the product page').toMatch(/^\d+$/);

    return productId;
}

/**
 * Store views created through the configure endpoint get no URL rewrites, so the product page is opened by its ID
 */
export async function gotoProductPage(page: Page, productId: string, storeCode: string) {
    await gotoStoreView(page, `/catalog/product/view/id/${productId}`, storeCode);
}

export const productTitle = (page: Page) => page.locator('h1').first();

export const productDescription = (page: Page) =>
    page.locator('#description, #product\\.info\\.description').first();
