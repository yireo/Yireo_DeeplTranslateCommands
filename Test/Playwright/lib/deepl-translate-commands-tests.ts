import {
    test,
    expect,
    Theme,
    PRODUCT_NAME,
    deeplApiKey,
    uniqueStoreCode,
    runMagento,
    runMagentoSuccessfully,
    cleanCaches,
    setApiKey,
    setupTranslationTarget,
    removeStoreView,
    gotoStoreView,
    gotoProductPage,
    getProductId,
    productTitle,
    productDescription,
} from './deepl-translate-commands';

/**
 * Scenarios shared by the Luma and Hyva spec files: The commands run on the CLI and the result is checked in the shop
 *
 * Without a DEEPL_API_KEY, only the scenarios that never reach the DeepL API run
 */
export function defineTranslateTests(theme: Theme) {
    let storeCode = '';

    test.beforeEach(async function ({page}) {
        storeCode = uniqueStoreCode();
        setApiKey('');
        await setupTranslationTarget(page, theme, storeCode);
    });

    test.afterEach(async function ({page}) {
        setApiKey('');
        await removeStoreView(page, theme, storeCode);
    });

    test('reports a dry run without changing the store view', async function ({page}) {
        const productId = await getProductId(page);

        const output = runMagentoSuccessfully(['deepl:translate:product', productId, storeCode, '--dry-run']);
        expect(output).toContain('Source locale: en_US (EN), Target locale: de_DE (DE)');
        expect(output).toContain(`[DRY RUN] Would translate: Translating product "${PRODUCT_NAME}"`);
        expect(output).toContain(`name: ${PRODUCT_NAME.length} chars`);

        await gotoProductPage(page, productId, storeCode);
        await expect(productTitle(page)).toHaveText(PRODUCT_NAME);
    });

    test('does nothing when the module is disabled', async function ({page}) {
        const productId = await getProductId(page);
        await setupTranslationTarget(page, theme, storeCode, {'yireo_deepl_translate/general/enabled': 0});

        const result = runMagento(['deepl:translate:product', productId, storeCode]);
        expect(result.status, result.output).toBe(1);
        expect(result.output).toContain('DeepL Translate is disabled');

        await gotoProductPage(page, productId, storeCode);
        await expect(productTitle(page)).toHaveText(PRODUCT_NAME);
    });

    test('fails without API key and leaves the store view untranslated', async function ({page}) {
        const productId = await getProductId(page);

        const result = runMagento(['deepl:translate:product', productId, storeCode]);
        expect(result.status, result.output).toBe(1);
        expect(result.output).toContain('DeepL API key is not configured');

        await gotoProductPage(page, productId, storeCode);
        await expect(productTitle(page)).toHaveText(PRODUCT_NAME);
    });

    test('stops at the character limit before anything is sent', async function ({page}) {
        const productId = await getProductId(page);
        const result = runMagento(['deepl:translate:products', storeCode, '--max-chars=1', '--no-interaction']);
        expect(result.status, result.output).toBe(1);
        expect(result.output).toContain('Character limit of 1 reached');
        expect(result.output).toContain('Characters sent to DeepL: 0');

        await gotoProductPage(page, productId, storeCode);
        await expect(productTitle(page)).toHaveText(PRODUCT_NAME);
    });

    test('reports a dry run of all CMS pages without creating store view copies', async function ({page}) {
        const output = runMagentoSuccessfully(['deepl:translate:cms-pages', storeCode, '--dry-run', '--no-interaction']);
        expect(output).toContain('[DRY RUN] Would translate: Translating CMS page "Enable Cookies"');
        expect(output).toContain('Total characters:');
        expect(output).toMatch(/Translation complete\. (\d+)\/\1 CMS pages processed\. 0 failed\./);

        await gotoStoreView(page, '/enable-cookies', storeCode);
        await expect(page).toHaveTitle(/Enable Cookies/);
        await expect(page.locator('h1').first()).toContainText('What are Cookies?');

        const rerun = runMagentoSuccessfully(['deepl:translate:cms-pages', storeCode, '--dry-run', '--no-interaction']);
        expect(rerun.match(/Found (\d+) CMS pages/)?.[1]).toBe(output.match(/Found (\d+) CMS pages/)?.[1]);
    });

    test('translates a product into the store view with DeepL', async function ({page}) {
        test.skip(!deeplApiKey(), 'No DEEPL_API_KEY available');
        const productId = await getProductId(page);
        setApiKey(deeplApiKey());

        const output = runMagentoSuccessfully(['deepl:translate:product', productId, storeCode]);
        expect(output).toContain('name: translated');
        expect(output).toContain('description: translated');
        cleanCaches();

        await gotoProductPage(page, productId, storeCode);
        await expect(productTitle(page)).not.toHaveText(PRODUCT_NAME);
        await expect(productTitle(page)).not.toHaveText('');
        await expect(productDescription(page).locator('strong')).toHaveCount(1);
        await expect(productDescription(page)).not.toContainText('comfortable');

        await gotoProductPage(page, productId, 'default');
        await expect(productTitle(page)).toHaveText(PRODUCT_NAME);
        await expect(productDescription(page)).toContainText('comfortable');

        const rerun = runMagentoSuccessfully(['deepl:translate:product', productId, storeCode]);
        expect(rerun).toContain('All attributes already translated');
    });
}
