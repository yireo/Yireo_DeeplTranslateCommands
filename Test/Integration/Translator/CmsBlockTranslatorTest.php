<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Translator;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterfaceFactory;
use Magento\Cms\Model\Block;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Yireo\DeeplTranslateCommands\Service\TranslationService;
use Yireo\DeeplTranslateCommands\Translator\CmsBlockTranslator;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class CmsBlockTranslatorTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_block/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_block/fields title,content
     */
    public function testDoesNotOverwriteBlockAssignedToMultipleStores(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $blockId = $this->createBlock('deepl-multi', [1, $targetStoreId]);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        try {
            $this->createTranslator($translationService)
                ->translate($blockId, $targetStoreId, 'EN', 'DE', false, new BufferedOutput());
            $this->fail('Expected exception');
        } catch (LocalizedException $e) {
            $this->assertStringContainsString('Not overwriting', $e->getMessage());
        }

        $block = Bootstrap::getObjectManager()->create(BlockRepositoryInterface::class)->getById($blockId);
        $this->assertSame('<p>Hello</p>', $block->getContent());
        $this->assertEqualsCanonicalizing([1, $targetStoreId], array_map('intval', (array)$block->getData('store_id')));
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_block/fields title,content,identifier
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_block/fields title,content,identifier
     */
    public function testCreatesSeparateBlockForTargetStore(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $blockId = $this->createBlock('deepl-all', [0]);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->exactly(2))->method('translate')
            ->willReturnCallback(fn(string $text, string $source, string $target, bool $isHtml) => $isHtml
                ? '<p>Hallo</p>'
                : 'DE ' . $text);

        $this->createTranslator($translationService)
            ->translate($blockId, $targetStoreId, 'EN', 'DE', false, new BufferedOutput());

        $collection = Bootstrap::getObjectManager()->create(CollectionFactory::class)->create();
        $collection->addFieldToFilter('identifier', 'deepl-all');
        $collection->addStoreFilter($targetStoreId, false);
        $targetBlock = $collection->getFirstItem();

        $this->assertNotEquals($blockId, (int)$targetBlock->getId());
        $this->assertSame('<p>Hallo</p>', $targetBlock->getContent());
        $this->assertSame('DE Block', $targetBlock->getTitle());

        $sourceBlock = Bootstrap::getObjectManager()->create(BlockRepositoryInterface::class)->getById($blockId);
        $this->assertSame('<p>Hello</p>', $sourceBlock->getContent());
        $this->assertSame([0], array_map('intval', (array)$sourceBlock->getData('store_id')));
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_block/fields content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_block/fields content
     */
    public function testNewBlockKeepsSourceTitleWhenOnlyContentIsTranslated(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $blockId = $this->createBlock('deepl-content', [0]);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->once())->method('translate')
            ->with('<p>Hello</p>', 'EN', 'DE', true)
            ->willReturn('<p>Hallo</p>');

        $this->createTranslator($translationService)
            ->translate($blockId, $targetStoreId, 'EN', 'DE', false, new BufferedOutput());

        $targetBlock = $this->findBlock('deepl-content', $targetStoreId);
        $this->assertNotEquals($blockId, (int)$targetBlock->getId());
        $this->assertSame('Block', $targetBlock->getTitle());
        $this->assertSame('<p>Hallo</p>', $targetBlock->getContent());
        $this->assertTrue((bool)$targetBlock->isActive());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_block/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_block/fields title,content
     */
    public function testUpdatesExistingBlockOfTargetStore(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $blockId = $this->createBlock('deepl-existing', [0]);
        $existingBlockId = $this->createBlock('deepl-existing', [$targetStoreId], 'Eigener Titel');

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->once())->method('translate')
            ->with('<p>Hello</p>', 'EN', 'DE', true)
            ->willReturn('<p>Hallo</p>');

        $output = new BufferedOutput();
        $this->createTranslator($translationService)
            ->translate($blockId, $targetStoreId, 'EN', 'DE', false, $output);
        $this->assertStringContainsString('title: skipped (already translated)', $output->fetch());

        $block = Bootstrap::getObjectManager()->create(BlockRepositoryInterface::class)->getById($existingBlockId);
        $this->assertSame('Eigener Titel', $block->getTitle());
        $this->assertSame('<p>Hallo</p>', $block->getContent());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_block/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_block/fields title,content
     */
    public function testDoesNotOverwriteSourceBlockAssignedToTargetStore(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $blockId = $this->createBlock('deepl-self', [$targetStoreId]);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('is itself assigned to the target store view');
        $this->createTranslator($translationService)
            ->translate($blockId, $targetStoreId, 'EN', 'DE', false, new BufferedOutput());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/yireo_deepl_translate/cms_block/fields title,content
     * @magentoConfigFixture current_store yireo_deepl_translate/cms_block/fields title,content
     */
    public function testDryRunCreatesNothing(): void
    {
        $targetStoreId = $this->getFixtureStoreId();
        $blockId = $this->createBlock('deepl-dry', [0]);

        $translationService = $this->createMock(TranslationService::class);
        $translationService->expects($this->never())->method('translate');

        $output = new BufferedOutput();
        $this->createTranslator($translationService)->translate($blockId, $targetStoreId, 'EN', 'DE', true, $output);

        $this->assertStringContainsString('Total characters: 17', $output->fetch());
        $this->assertNull($this->findBlock('deepl-dry', $targetStoreId, false));
    }

    private function findBlock(string $identifier, int $storeId, bool $required = true): ?Block
    {
        $collection = Bootstrap::getObjectManager()->create(CollectionFactory::class)->create();
        $collection->addFieldToFilter('identifier', $identifier);
        $collection->addStoreFilter($storeId, false);
        $item = $collection->getFirstItem();
        if (!$item->getId()) {
            $this->assertFalse($required, 'Block not found');
            return null;
        }

        return Bootstrap::getObjectManager()->create(BlockRepositoryInterface::class)->getById($item->getId());
    }

    private function createTranslator(TranslationService $translationService): CmsBlockTranslator
    {
        return Bootstrap::getObjectManager()->create(
            CmsBlockTranslator::class,
            ['translationService' => $translationService]
        );
    }

    private function createBlock(string $identifier, array $storeIds, string $title = 'Block'): int
    {
        $objectManager = Bootstrap::getObjectManager();
        $block = $objectManager->get(BlockInterfaceFactory::class)->create();
        $block->setIdentifier($identifier);
        $block->setTitle($title);
        $block->setContent('<p>Hello</p>');
        $block->setIsActive(true);
        $block->setData('store_id', $storeIds);

        return (int)$objectManager->get(BlockRepositoryInterface::class)->save($block)->getId();
    }

    private function getFixtureStoreId(): int
    {
        return (int)Bootstrap::getObjectManager()->get(StoreRepositoryInterface::class)->get('fixturestore')->getId();
    }
}
