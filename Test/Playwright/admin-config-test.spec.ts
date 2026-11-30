import {test, expect, configureStore} from '@yireo-deepltranslatecommands/deepl-translate-commands';

const adminPath = (): string => (process.env.ADMIN_PATH ?? '').trim().replace(/^\/+|\/+$/g, '') || 'admin';

const adminUser = {
    username: 'deepl_translate_admin',
    password: 'P@ssw0rd1234x',
    email: 'deepl_translate_admin@example.com',
    firstname: 'DeepL',
    lastname: 'Admin',
};

/**
 * Checks the DeepL Translate section in Stores > Configuration, which is the same for Luma and Hyva
 */
test.describe('DeepL translate configuration (Admin Panel)', function () {
    test.beforeEach(async function ({page}) {
        await configureStore(page, 'luma', {
            config: {'admin/security/use_form_key': 0},
            adminUser: {
                ...adminUser,
                resources: [
                    'Magento_Backend::admin',
                    'Magento_Backend::stores',
                    'Magento_Backend::stores_settings',
                    'Magento_Config::config',
                    'Yireo_DeeplTranslateCommands::config',
                ],
            },
        });

        await page.goto('/' + adminPath() + '/');
        await page.locator('#username').fill(adminUser.username);
        await page.locator('#login').fill(adminUser.password);
        await page.locator('.action-login').click();
        await expect(page.locator('#login'), 'Admin login failed').toHaveCount(0);

        await page.goto('/' + adminPath() + '/admin/system_config/edit/section/yireo_deepl_translate/');
    });

    test('shows the DeepL Translate section with a masked API key field', async function ({page}) {
        await expect(page.locator('#yireo_deepl_translate_general-head')).toContainText('General');
        await expect(page.locator('#yireo_deepl_translate_general_enabled')).toBeAttached();
        await expect(page.locator('#yireo_deepl_translate_general_api_key')).toHaveAttribute('type', 'password');
    });

    test('only offers store view scoped text attributes for products', async function ({page}) {
        const options = page.locator('#yireo_deepl_translate_product_attributes option');
        await expect(options.first()).toBeAttached();
        const values = await options.evaluateAll(elements => elements.map(element => (element as HTMLOptionElement).value));

        expect(values).toContain('name');
        expect(values).toContain('description');
        expect(values).not.toContain('sku');
        expect(values).not.toContain('url_key');
        expect(values).not.toContain('price');
    });

    test('only offers translatable CMS fields', async function ({page}) {
        const values = await page.locator('#yireo_deepl_translate_cms_block_fields option')
            .evaluateAll(elements => elements.map(element => (element as HTMLOptionElement).value));

        expect(values).toEqual(['title', 'content']);
    });
});
