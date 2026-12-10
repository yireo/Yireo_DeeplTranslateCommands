<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Translator;

use Magento\Cms\Api\Data\PageInterfaceFactory;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Yireo\DeeplTranslateCommands\Service\TranslationService;
use Yireo\DeeplTranslateCommands\Translator\CmsPageTranslator;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class CmsPageTranslatorTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_page/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_page/fields title,content
     */
    public function testCreatesSeparatePageWithAllSourceFields(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $pageId = $this->createPage('deepl-page', [1]);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->exactly(2))->method('translate')
            ->willReturnCallback(fn(string $text, string $source, string $target, bool $isHtml) => $isHtml
                ? '<p>Hallo</p>'
                : 'DE ' . $text);

        $output = new BufferedOutput();
        $this->createTranslator($translationService)
            ->translate($pageId, $targetStoreId, 'EN', 'DE', false, $output);
        $this->assertStringContainsString('CMS page "deepl-page" saved for store ' . $targetStoreId, $output->fetch());

        $targetPage = $this->findPage('deepl-page', $targetStoreId);
        $this->assertNotSame($pageId, (int)$targetPage->getId());
        $this->assertSame('DE Page', $targetPage->getTitle());
        $this->assertSame('<p>Hallo</p>', $targetPage->getContent());
        $this->assertSame('Heading', $targetPage->getContentHeading());
        $this->assertSame('Meta description', $targetPage->getMetaDescription());
        $this->assertSame('1column', $targetPage->getPageLayout());
        $this->assertTrue((bool)$targetPage->isActive());
        $this->assertSame([$targetStoreId], array_map('intval', (array)$targetPage->getData('store_id')));

        $sourcePage = $this->loadPage($pageId);
        $this->assertSame('Page', $sourcePage->getTitle());
        $this->assertSame('<p>Hello</p>', $sourcePage->getContent());
        $this->assertSame([1], array_map('intval', (array)$sourcePage->getData('store_id')));
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_page/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_page/fields title,content
     */
    public function testRefusesSourcePageOfAllStoreViewsBeforeTranslating(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $pageId = $this->createPage('deepl-all', [0]);

        $this->assertTranslationRefused($pageId, $targetStoreId, 'The URL "deepl-all" is already in use');
        $this->assertSame([$pageId], $this->getPageIds('deepl-all'));
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_page/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_page/fields title,content
     */
    public function testUpdatesOnlyTranslatedFieldsOfExistingStorePage(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $pageId = $this->createPage('deepl-update', [1]);
        $existingPageId = $this->createPage('deepl-update', [$targetStoreId], [
            'title' => 'Page',
            'content' => '<p>Alt</p>',
            'meta_description' => 'Eigene Beschreibung',
        ]);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->once())->method('translate')
            ->with('Page', 'EN', 'DE', false)
            ->willReturn('Seite');

        $output = new BufferedOutput();
        $this->createTranslator($translationService)
            ->translate($pageId, $targetStoreId, 'EN', 'DE', false, $output);
        $this->assertStringContainsString('content: skipped (already translated)', $output->fetch());

        $targetPage = $this->loadPage($existingPageId);
        $this->assertSame('Seite', $targetPage->getTitle());
        $this->assertSame('<p>Alt</p>', $targetPage->getContent());
        $this->assertSame('Eigene Beschreibung', $targetPage->getMetaDescription());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDataFixture Magento/Store/_files/second_store.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_page/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_page/fields title,content
     */
    public function testDoesNotOverwritePageAssignedToMultipleStores(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $secondStoreId = (int)Bootstrap::getObjectManager()->get(StoreRepositoryInterface::class)
            ->get('fixture_second_store')->getId();
        $pageId = $this->createPage('deepl-source', [1]);
        $multiPageId = $this->createPage('deepl-source', [$secondStoreId, $targetStoreId]);

        $this->assertTranslationRefused($pageId, $targetStoreId, 'assigned to multiple store views');

        $page = $this->loadPage($multiPageId);
        $this->assertSame('<p>Hello</p>', $page->getContent());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_page/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_page/fields title,content
     */
    public function testDoesNotOverwriteSourcePageAssignedToTargetStore(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $pageId = $this->createPage('deepl-self', [$targetStoreId]);

        $this->assertTranslationRefused($pageId, $targetStoreId, 'is itself assigned to the target store view');

        $this->assertSame('<p>Hello</p>', $this->loadPage($pageId)->getContent());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_page/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_page/fields title,content
     */
    public function testDryRunCreatesNothing(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $pageId = $this->createPage('deepl-dry', [1]);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $output = new BufferedOutput();
        $this->createTranslator($translationService)->translate($pageId, $targetStoreId, 'EN', 'DE', true, $output);

        $this->assertStringContainsString('Total characters: 16', $output->fetch());
        $this->assertSame([$pageId], $this->getPageIds('deepl-dry'));
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_page/fields identifier,custom_theme
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_page/fields identifier,custom_theme
     */
    public function testRejectsConfigurationWithoutTranslatableFields(): void
    {
        $this->assertTranslationRefused(1, $this->getFixtureStoreId(), 'No CMS page fields configured');
    }

    private function assertTranslationRefused(int $pageId, int $targetStoreId, string $message): void
    {
        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        try {
            $this->createTranslator($translationService)
                ->translate($pageId, $targetStoreId, 'EN', 'DE', false, new BufferedOutput());
            $this->fail('Expected exception');
        } catch (LocalizedException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    private function createTranslator(TranslationService $translationService): CmsPageTranslator
    {
        return Bootstrap::getObjectManager()->create(
            CmsPageTranslator::class,
            ['translationService' => $translationService]
        );
    }

    private function createPage(string $identifier, array $storeIds, array $data = []): int
    {
        $objectManager = Bootstrap::getObjectManager();
        $page = $objectManager->get(PageInterfaceFactory::class)->create();
        $page->setData($data + [
            'identifier' => $identifier,
            'title' => 'Page',
            'content' => '<p>Hello</p>',
            'content_heading' => 'Heading',
            'meta_description' => 'Meta description',
            'page_layout' => '1column',
            'is_active' => 1,
        ]);
        $page->setData('store_id', $storeIds);

        return (int)$objectManager->get(PageRepositoryInterface::class)->save($page)->getId();
    }

    private function loadPage(int $pageId): Page
    {
        $page = Bootstrap::getObjectManager()->create(Page::class);
        $page->load($pageId);

        return $page;
    }

    private function findPage(string $identifier, int $storeId): Page
    {
        $collection = Bootstrap::getObjectManager()->create(CollectionFactory::class)->create();
        $collection->addFieldToFilter('identifier', $identifier);
        $collection->addStoreFilter($storeId, false);

        $page = $collection->getFirstItem();
        $this->assertInstanceOf(Page::class, $page);

        return $this->loadPage((int)$page->getId());
    }

    private function getPageIds(string $identifier): array
    {
        $collection = Bootstrap::getObjectManager()->create(CollectionFactory::class)->create();
        $collection->addFieldToFilter('identifier', $identifier);

        return array_map('intval', $collection->getAllIds());
    }

    private function getFixtureStoreId(): int
    {
        return (int)Bootstrap::getObjectManager()->get(StoreRepositoryInterface::class)->get('fixturestore')->getId();
    }
}
