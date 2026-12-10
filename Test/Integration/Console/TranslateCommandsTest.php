<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Console;

use DeepL\DeepLClient;
use DeepL\TextResult;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterfaceFactory;
use Magento\Cms\Api\Data\PageInterfaceFactory;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateCategoriesCommand;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateCategoryCommand;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateCmsBlockCommand;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateCmsBlocksCommand;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateCmsPageCommand;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateCmsPagesCommand;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateProductCommand;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateProductsCommand;
use Yireo\DeeplTranslateCommands\Service\DeeplClientFactory;
use Yireo\DeeplTranslateCommands\Service\TranslationService;
use Yireo\DeeplTranslateCommands\Translator\ProductTranslator;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation disabled
 */
class TranslateCommandsTest extends TestCase
{
    /**
     * @dataProvider getCommands
     */
    public function testFailsWhenModuleIsDisabled(string $commandClass, array $arguments): void
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create($commandClass));
        $exitCode = $tester->execute($arguments + ['store_code' => 'default'], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('DeepL Translate is disabled', $tester->getDisplay());
    }

    public static function getCommands(): array
    {
        return [
            [TranslateProductCommand::class, ['id' => '1']],
            [TranslateProductsCommand::class, []],
            [TranslateCategoryCommand::class, ['id' => '1']],
            [TranslateCategoriesCommand::class, []],
            [TranslateCmsPageCommand::class, ['id' => '1']],
            [TranslateCmsPagesCommand::class, []],
            [TranslateCmsBlockCommand::class, ['id' => '1']],
            [TranslateCmsBlocksCommand::class, []],
        ];
    }

    /**
     * @magentoDbIsolation disabled
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoConfigFixture default/yireo_deepl_translate/general/enabled 1
     * @magentoConfigFixture current_store yireo_deepl_translate/general/enabled 1
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture default/general/locale/code en_US
     * @magentoConfigFixture admin_store general/locale/code en_US
     * @magentoConfigFixture fixturestore_store general/locale/code de_DE
     */
    public function testDryRunWorksWithoutApiKey(): void
    {
        $productId = $this->getProductId();
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(TranslateProductCommand::class));
        $exitCode = $tester->execute(
            ['id' => (string)$productId, 'store_code' => 'fixturestore', '--dry-run' => true],
            ['interactive' => false]
        );

        $display = $tester->getDisplay();
        $this->assertSame(Command::SUCCESS, $exitCode, $display);
        $this->assertStringContainsString('Source locale: en_US (EN), Target locale: de_DE (DE)', $display);
        $this->assertStringContainsString('[DRY RUN]', $display);
        $this->assertStringContainsString('description: 32 chars', $display);
    }

    /**
     * @magentoDbIsolation disabled
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoConfigFixture default/yireo_deepl_translate/general/enabled 1
     * @magentoConfigFixture current_store yireo_deepl_translate/general/enabled 1
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name
     * @magentoConfigFixture default/general/locale/code en_US
     * @magentoConfigFixture admin_store general/locale/code en_US
     * @magentoConfigFixture fixturestore_store general/locale/code de_DE
     */
    public function testRealRunFailsWithoutApiKey(): void
    {
        $tester = new CommandTester(Bootstrap::getObjectManager()->create(TranslateProductCommand::class));
        $exitCode = $tester->execute(
            ['id' => (string)$this->getProductId(), 'store_code' => 'fixturestore'],
            ['interactive' => false]
        );

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('DeepL API key is not configured', $tester->getDisplay());
    }

    /**
     * @magentoDbIsolation disabled
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoConfigFixture default/yireo_deepl_translate/general/enabled 1
     * @magentoConfigFixture current_store yireo_deepl_translate/general/enabled 1
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture default/general/locale/code en_US
     * @magentoConfigFixture admin_store general/locale/code en_US
     * @magentoConfigFixture fixturestore_store general/locale/code de_DE
     */
    public function testTranslatesProductThroughDeeplClient(): void
    {
        $client = $this->createMock(DeepLClient::class);
        $client->expects($this->exactly(2))->method('translateText')
            ->willReturnCallback(fn(string $text, string $source, string $target, array $options) => match ($text) {
                'Simple Product' => new TextResult('Einfaches Produkt', 'en', 14),
                default => new TextResult('Beschreibung mit <b>HTML-Tag</b>', 'en', 32),
            });

        $tester = $this->createProductCommandTester($client);
        $exitCode = $tester->execute(
            ['id' => (string)$this->getProductId(), 'store_code' => 'fixturestore'],
            ['interactive' => false]
        );
        $this->assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());

        $storeProduct = $this->getStoreProduct();
        $this->assertSame('Einfaches Produkt', $storeProduct->getName());
        $this->assertSame('Beschreibung mit <b>HTML-Tag</b>', $storeProduct->getData('description'));
    }

    /**
     * @magentoDbIsolation disabled
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoConfigFixture default/yireo_deepl_translate/general/enabled 1
     * @magentoConfigFixture current_store yireo_deepl_translate/general/enabled 1
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture default/general/locale/code en_US
     * @magentoConfigFixture admin_store general/locale/code en_US
     * @magentoConfigFixture fixturestore_store general/locale/code de_DE
     */
    public function testUnsafeTranslationIsNotSaved(): void
    {
        $client = $this->createMock(DeepLClient::class);
        $client->method('translateText')
            ->willReturnCallback(fn(string $text) => match ($text) {
                'Simple Product' => new TextResult('Einfaches Produkt', 'en', 14),
                default => new TextResult('Beschreibung<script>alert(1)</script>', 'en', 32),
            });

        $tester = $this->createProductCommandTester($client);
        $exitCode = $tester->execute(
            ['id' => (string)$this->getProductId(), 'store_code' => 'fixturestore'],
            ['interactive' => false]
        );

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('HTML tags that are not in the source: script', $tester->getDisplay());
        $this->assertSame('Simple Product', $this->getStoreProduct()->getName());
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/category.php
     */
    public function testCategoriesCommandSkipsRootCategories(): void
    {
        $ids = array_map('intval', $this->getEntityIds(TranslateCategoriesCommand::class));

        $this->assertContains(333, $ids);
        $this->assertNotContains(1, $ids);
        $this->assertNotContains(2, $ids);
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     */
    public function testCmsCommandsOnlyPickAllStoreViewsItems(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeId = (int)$objectManager->get(StoreRepositoryInterface::class)->get('fixturestore')->getId();

        $pageIds = [];
        $blockIds = [];
        try {
            $this->assertOnlyAllStoreViewsItemsAreListed($storeId, $pageIds, $blockIds);
        } finally {
            foreach ($pageIds as $pageId) {
                $objectManager->get(PageRepositoryInterface::class)->deleteById($pageId);
            }
            foreach ($blockIds as $blockId) {
                $objectManager->get(BlockRepositoryInterface::class)->deleteById($blockId);
            }
        }
    }

    private function assertOnlyAllStoreViewsItemsAreListed(int $storeId, array &$pageIds, array &$blockIds): void
    {
        $objectManager = Bootstrap::getObjectManager();
        foreach ([0, $storeId] as $pageStoreId) {
            $page = $objectManager->get(PageInterfaceFactory::class)->create();
            $page->setData([
                'identifier' => 'deepl-list-' . $pageStoreId,
                'title' => 'Page',
                'is_active' => 1,
                'store_id' => [$pageStoreId],
            ]);
            $pageIds[] = (int)$objectManager->get(PageRepositoryInterface::class)->save($page)->getId();

            $block = $objectManager->get(BlockInterfaceFactory::class)->create();
            $block->setData([
                'identifier' => 'deepl-list',
                'title' => 'Block',
                'is_active' => 1,
                'store_id' => [$pageStoreId],
            ]);
            $blockIds[] = (int)$objectManager->get(BlockRepositoryInterface::class)->save($block)->getId();
        }

        $listedPageIds = array_map('intval', $this->getEntityIds(TranslateCmsPagesCommand::class));
        $this->assertContains($pageIds[0], $listedPageIds);
        $this->assertNotContains($pageIds[1], $listedPageIds);

        $listedBlockIds = array_map('intval', $this->getEntityIds(TranslateCmsBlocksCommand::class));
        $this->assertContains($blockIds[0], $listedBlockIds);
        $this->assertNotContains($blockIds[1], $listedBlockIds);
    }

    private function createProductCommandTester(DeepLClient $client): CommandTester
    {
        $objectManager = Bootstrap::getObjectManager();
        $factory = $this->createMock(DeeplClientFactory::class);
        $factory->method('create')->willReturn($client);

        $translationService = $objectManager->create(TranslationService::class, ['deeplClientFactory' => $factory]);
        $productTranslator = $objectManager->create(
            ProductTranslator::class,
            ['translationService' => $translationService]
        );

        return new CommandTester(
            $objectManager->create(TranslateProductCommand::class, ['productTranslator' => $productTranslator])
        );
    }

    private function getEntityIds(string $commandClass): array
    {
        $command = Bootstrap::getObjectManager()->create($commandClass);

        return (new ReflectionMethod($command, 'getEntityIds'))->invoke($command);
    }

    private function getProductId(): int
    {
        return (int)Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class)->get('simple')->getId();
    }

    private function getStoreProduct(): Product
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeId = (int)$objectManager->get(StoreRepositoryInterface::class)->get('fixturestore')->getId();

        $product = $objectManager->create(ProductRepositoryInterface::class)->get('simple', false, $storeId, true);
        $this->assertInstanceOf(Product::class, $product);

        return $product;
    }
}
