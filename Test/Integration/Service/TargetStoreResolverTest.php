<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Service;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\Store\Model\ResourceModel\Store as StoreResource;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Service\TargetStoreResolver;

class TargetStoreResolverTest extends TestCase
{
    public function testRejectsAdminStore(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('admin store view');
        $this->getResolver()->resolve('admin');
    }

    public function testRejectsSingleStoreMode(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('multiple store views');
        $this->getResolver()->resolve('default');
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/general/locale/code en_US
     * @magentoConfigFixture admin_store general/locale/code en_US
     * @magentoConfigFixture fixturestore_store general/locale/code en_US
     */
    public function testRejectsStoreWithSameLocale(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('same language');
        $this->getResolver()->resolve('fixturestore');
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/general/locale/code en_US
     * @magentoConfigFixture admin_store general/locale/code en_US
     * @magentoConfigFixture fixturestore_store general/locale/code de_DE
     */
    public function testResolvesStoreWithOtherLocale(): void
    {
        $target = $this->getResolver()->resolve('fixturestore');

        $storeId = (int)Bootstrap::getObjectManager()->get(StoreRepositoryInterface::class)->get('fixturestore')->getId();
        $this->assertSame($storeId, $target->storeId);
        $this->assertSame('EN', $target->sourceLanguage);
        $this->assertSame('DE', $target->targetLanguage);
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/general/locale/code en_US
     * @magentoConfigFixture admin_store general/locale/code en_US
     * @magentoConfigFixture fixturestore_store general/locale/code en_GB
     */
    public function testRejectsRegionalVariantOfSourceLanguage(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('same language');
        $this->getResolver()->resolve('fixturestore');
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/general/locale/code pt_BR
     * @magentoConfigFixture admin_store general/locale/code pt_BR
     * @magentoConfigFixture fixturestore_store general/locale/code pt_PT
     */
    public function testRejectsOtherPortugueseVariant(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('same language');
        $this->getResolver()->resolve('fixturestore');
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/general/locale/code de_DE
     * @magentoConfigFixture admin_store general/locale/code de_DE
     * @magentoConfigFixture fixturestore_store general/locale/code en_GB
     */
    public function testResolvesRegionalTargetOfOtherLanguage(): void
    {
        $target = $this->getResolver()->resolve('fixturestore');

        $this->assertSame('DE', $target->sourceLanguage);
        $this->assertSame('EN-GB', $target->targetLanguage);
        $this->assertSame('fixturestore', $target->storeCode);
        $this->assertSame('de_DE', $target->sourceLocale);
        $this->assertSame('en_GB', $target->targetLocale);
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoConfigFixture default/general/locale/code en_US
     * @magentoConfigFixture admin_store general/locale/code en_US
     * @magentoConfigFixture fixturestore_store general/locale/code xx_XX
     */
    public function testRejectsUnsupportedTargetLocale(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Unsupported locale');
        $this->getResolver()->resolve('fixturestore');
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     */
    public function testRejectsUnknownStore(): void
    {
        $this->expectException(NoSuchEntityException::class);
        $this->getResolver()->resolve('does_not_exist');
    }

    /**
     * @magentoDataFixture Magento/Store/_files/core_fixturestore.php
     * @magentoDbIsolation enabled
     * @magentoAppIsolation enabled
     */
    public function testRejectsInactiveStore(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $store = $objectManager->get(StoreRepositoryInterface::class)->get('fixturestore');
        $store->setIsActive(0);
        $objectManager->get(StoreResource::class)->save($store);
        $objectManager->get(StoreRepositoryInterface::class)->clean();

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('is not active');
        $objectManager->create(TargetStoreResolver::class)->resolve('fixturestore');
    }

    private function getResolver(): TargetStoreResolver
    {
        return Bootstrap::getObjectManager()->get(TargetStoreResolver::class);
    }
}
