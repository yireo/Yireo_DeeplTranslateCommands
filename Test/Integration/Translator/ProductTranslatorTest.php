<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Translator;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Framework\Exception\LocalizedException;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Yireo\DeeplTranslateCommands\Service\TranslationService;
use Yireo\DeeplTranslateCommands\Translator\ProductTranslator;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation disabled
 */
class ProductTranslatorTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name,description,sku,url_key
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name,description,sku,url_key
     */
    public function testOnlyTranslatedAttributesAreStoredForTargetStore(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeId = (int)$objectManager->get(StoreRepositoryInterface::class)->get('fixturestore')->getId();
        $productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $product = $productRepository->get('simple');

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->exactly(2))->method('translate')
            ->willReturnCallback(fn(string $text) => 'DE ' . $text);

        $translator = $objectManager->create(ProductTranslator::class, ['translationService' => $translationService]);
        $translator->translate((int)$product->getId(), $storeId, 'EN', 'DE', false, new BufferedOutput());

        $this->assertEqualsCanonicalizing(
            ['name', 'description'],
            $this->getStoreAttributeCodes((int)$product->getData($this->getLinkField()), $storeId)
        );

        $storeProduct = $productRepository->get('simple', false, $storeId, true);
        $this->assertSame('DE Simple Product', $storeProduct->getName());
        $this->assertSame('simple', $storeProduct->getSku());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name,description
     */
    public function testDryRunDoesNotTranslateOrSave(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeId = $this->getFixtureStoreId();
        $product = $objectManager->get(ProductRepositoryInterface::class)->get('simple');

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $output = new BufferedOutput();
        $this->createTranslator($translationService)
            ->translate((int)$product->getId(), $storeId, 'EN', 'DE', true, $output);

        $display = $output->fetch();
        $this->assertStringContainsString('[DRY RUN] Would translate: Translating product "Simple Product"', $display);
        $this->assertStringContainsString('name: 14 chars', $display);
        $this->assertSame([], $this->getStoreAttributeCodes((int)$product->getData($this->getLinkField()), $storeId));
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name,description
     */
    public function testSkipsTranslatedAttributesUnlessForced(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeId = $this->getFixtureStoreId();
        $productId = (int)$objectManager->get(ProductRepositoryInterface::class)->get('simple')->getId();
        $objectManager->get(ProductAction::class)->updateAttributes([$productId], ['name' => 'Bestehend'], $storeId);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->once())->method('translate')
            ->with('Description with <b>html tag</b>', 'EN', 'DE', true)
            ->willReturn('Beschreibung mit <b>HTML-Tag</b>');

        $output = new BufferedOutput();
        $this->createTranslator($translationService)->translate($productId, $storeId, 'EN', 'DE', false, $output);
        $this->assertStringContainsString('name: skipped (already translated)', $output->fetch());

        $storeProduct = $objectManager->create(ProductRepositoryInterface::class)->getById($productId, false, $storeId);
        $this->assertSame('Bestehend', $storeProduct->getName());
        $this->assertSame('Beschreibung mit <b>HTML-Tag</b>', $storeProduct->getData('description'));

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->exactly(2))->method('translate')
            ->willReturnCallback(fn(string $text) => 'DE ' . $text);

        $this->createTranslator($translationService)
            ->translate($productId, $storeId, 'EN', 'DE', false, new BufferedOutput(), true);

        $storeProduct = $objectManager->create(ProductRepositoryInterface::class)->getById($productId, false, $storeId);
        $this->assertSame('DE Simple Product', $storeProduct->getName());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes sku,url_key
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes sku,url_key
     */
    public function testRejectsConfigurationWithoutTranslatableAttributes(): void
    {
        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('No translatable product attributes');
        $this->createTranslator($translationService)
            ->translate(1, $this->getFixtureStoreId(), 'EN', 'DE', false, new BufferedOutput());
    }

    /**
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name
     */
    public function testRejectsAdminStore(): void
    {
        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $translator = Bootstrap::getObjectManager()->create(
            ProductTranslator::class,
            ['translationService' => $translationService]
        );

        $this->expectExceptionMessage('admin store view');
        $translator->translate(1, 0, 'EN', 'DE', false, new BufferedOutput());
    }

    /**
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name
     * @magentoConfigFixture current_store yireo_deepl_translate/product/attributes name
     */
    public function testRejectsSingleStoreMode(): void
    {
        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $translator = Bootstrap::getObjectManager()->create(
            ProductTranslator::class,
            ['translationService' => $translationService]
        );

        $this->expectExceptionMessage('multiple store views');
        $translator->translate(1, 1, 'EN', 'DE', false, new BufferedOutput());
    }

    private function createTranslator(TranslationService $translationService): ProductTranslator
    {
        return Bootstrap::getObjectManager()->create(
            ProductTranslator::class,
            ['translationService' => $translationService]
        );
    }

    private function getFixtureStoreId(): int
    {
        return (int)Bootstrap::getObjectManager()->get(StoreRepositoryInterface::class)->get('fixturestore')->getId();
    }

    private function getStoreAttributeCodes(int $linkId, int $storeId): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $eavConfig = $objectManager->get(EavConfig::class);

        $codes = [];
        foreach (['varchar', 'text', 'int', 'decimal', 'datetime'] as $type) {
            $attributeIds = $connection->fetchCol(
                $connection->select()
                    ->from($resource->getTableName('catalog_product_entity_' . $type), ['attribute_id'])
                    ->where($this->getLinkField() . ' = ?', $linkId)
                    ->where('store_id = ?', $storeId)
            );
            foreach ($attributeIds as $attributeId) {
                $codes[] = $eavConfig->getAttribute('catalog_product', (int)$attributeId)->getAttributeCode();
            }
        }

        return $codes;
    }

    private function getLinkField(): string
    {
        return Bootstrap::getObjectManager()->get(MetadataPool::class)
            ->getMetadata(ProductInterface::class)
            ->getLinkField();
    }
}
