<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Translator;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\CategoryRepository;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Yireo\DeeplTranslateCommands\Service\TranslationService;
use Yireo\DeeplTranslateCommands\Translator\CategoryTranslator;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class CategoryTranslatorTest extends TestCase
{
    private const CATEGORY_ID = 333;

    protected function tearDown(): void
    {
        $this->removeSharedCategoryRepository();
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/category.php
     * @magentoConfigFixture default/yireo_deepl_translate/category/attributes name,description,url_key
     * @magentoConfigFixture current_store yireo_deepl_translate/category/attributes name,description,url_key
     */
    public function testOnlyTranslatedAttributesAreStoredForTargetStore(): void
    {
        $storeId = $this->getFixtureStoreId();
        $this->setDefaultDescription('<p>Nice category</p>');

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->exactly(2))->method('translate')
            ->willReturnCallback(fn(string $text, string $source, string $target, bool $isHtml) => $isHtml
                ? '<p>Schöne Kategorie</p>'
                : 'DE ' . $text);

        $output = new BufferedOutput();
        $this->createTranslator($translationService)
            ->translate(self::CATEGORY_ID, $storeId, 'EN', 'DE', false, $output);
        $this->assertStringContainsString('Category 333 saved.', $output->fetch());

        $this->assertEqualsCanonicalizing(['name', 'description'], $this->getStoreAttributeCodes($storeId));

        $storeCategory = $this->loadCategory($storeId);
        $this->assertSame('DE Category 1', $storeCategory->getName());
        $this->assertSame('<p>Schöne Kategorie</p>', $storeCategory->getDescription());

        $defaultCategory = $this->loadCategory(Store::DEFAULT_STORE_ID);
        $this->assertSame('Category 1', $defaultCategory->getName());
        $this->assertSame('<p>Nice category</p>', $defaultCategory->getDescription());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/category.php
     * @magentoConfigFixture default/yireo_deepl_translate/category/attributes name
     * @magentoConfigFixture current_store yireo_deepl_translate/category/attributes name
     */
    public function testDryRunDoesNotTranslateOrSave(): void
    {
        $storeId = $this->getFixtureStoreId();
        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $output = new BufferedOutput();
        $this->createTranslator($translationService)
            ->translate(self::CATEGORY_ID, $storeId, 'EN', 'DE', true, $output);

        $this->assertStringContainsString('name: 10 chars', $output->fetch());
        $this->assertSame([], $this->getStoreAttributeCodes($storeId));
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Catalog/_files/category.php
     * @magentoConfigFixture default/yireo_deepl_translate/category/attributes name
     * @magentoConfigFixture current_store yireo_deepl_translate/category/attributes name
     */
    public function testSkipsTranslatedAttributesUnlessForced(): void
    {
        $storeId = $this->getFixtureStoreId();
        $objectManager = Bootstrap::getObjectManager();
        $category = $this->loadCategory($storeId);
        $category->setStoreId($storeId);
        $category->setName('Bestehend');
        $objectManager->get(CategoryResource::class)->saveAttribute($category, 'name');

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $output = new BufferedOutput();
        $this->createTranslator($translationService)
            ->translate(self::CATEGORY_ID, $storeId, 'EN', 'DE', false, $output);
        $this->assertStringContainsString('All attributes already translated', $output->fetch());

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->once())->method('translate')
            ->with('Category 1', 'EN', 'DE', false)
            ->willReturn('Kategorie 1');

        $this->createTranslator($translationService)
            ->translate(self::CATEGORY_ID, $storeId, 'EN', 'DE', false, new BufferedOutput(), true);

        $this->assertSame('Kategorie 1', $this->loadCategory($storeId)->getName());
    }

    /**
     * @magentoConfigFixture default/yireo_deepl_translate/category/attributes name
     * @magentoConfigFixture current_store yireo_deepl_translate/category/attributes name
     */
    public function testRejectsAdminStore(): void
    {
        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('admin store view');
        $this->createTranslator($translationService)
            ->translate(self::CATEGORY_ID, 0, 'EN', 'DE', false, new BufferedOutput());
    }

    /**
     * @magentoAppIsolation enabled
     * @magentoConfigFixture default/yireo_deepl_translate/category/attributes name
     * @magentoConfigFixture current_store yireo_deepl_translate/category/attributes name
     */
    public function testRejectsSingleStoreMode(): void
    {
        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $this->expectException(LocalizedException::class);
        Bootstrap::getObjectManager()->get(StoreManagerInterface::class)->reinitStores();

        $this->expectExceptionMessage('multiple store views');
        $this->createTranslator($translationService)
            ->translate(self::CATEGORY_ID, 1, 'EN', 'DE', false, new BufferedOutput());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/category/attributes url_key,url_path
     * @magentoConfigFixture current_store yireo_deepl_translate/category/attributes url_key,url_path
     */
    public function testRejectsConfigurationWithoutTranslatableAttributes(): void
    {
        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('No translatable category attributes');
        $this->createTranslator($translationService)
            ->translate(self::CATEGORY_ID, $this->getFixtureStoreId(), 'EN', 'DE', false, new BufferedOutput());
    }

    private function createTranslator(TranslationService $translationService): CategoryTranslator
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->removeSharedCategoryRepository();

        return $objectManager->create(CategoryTranslator::class, [
            'translationService' => $translationService,
            'categoryRepository' => $objectManager->create(CategoryRepositoryInterface::class),
        ]);
    }

    private function removeSharedCategoryRepository(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->assertInstanceOf(ObjectManager::class, $objectManager);
        $objectManager->removeSharedInstance(CategoryRepository::class);
    }

    private function loadCategory(int $storeId): Category
    {
        $category = Bootstrap::getObjectManager()->create(Category::class);
        $category->setStoreId($storeId);
        $category->load(self::CATEGORY_ID);

        return $category;
    }

    private function setDefaultDescription(string $description): void
    {
        $category = $this->loadCategory(Store::DEFAULT_STORE_ID);
        $category->setDescription($description);
        Bootstrap::getObjectManager()->get(CategoryResource::class)->saveAttribute($category, 'description');
    }

    private function getStoreAttributeCodes(int $storeId): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $eavConfig = $objectManager->get(EavConfig::class);
        $linkField = $objectManager->get(MetadataPool::class)->getMetadata(CategoryInterface::class)->getLinkField();
        $linkId = (int)$this->loadCategory(Store::DEFAULT_STORE_ID)->getData($linkField);

        $codes = [];
        foreach (['varchar', 'text', 'int', 'decimal', 'datetime'] as $type) {
            $attributeIds = $connection->fetchCol(
                $connection->select()
                    ->from($resource->getTableName('catalog_category_entity_' . $type), ['attribute_id'])
                    ->where($linkField . ' = ?', $linkId)
                    ->where('store_id = ?', $storeId)
            );
            foreach ($attributeIds as $attributeId) {
                $codes[] = $eavConfig->getAttribute('catalog_category', (int)$attributeId)->getAttributeCode();
            }
        }

        return $codes;
    }

    private function getFixtureStoreId(): int
    {
        return (int)Bootstrap::getObjectManager()->get(StoreRepositoryInterface::class)->get('fixturestore')->getId();
    }
}
