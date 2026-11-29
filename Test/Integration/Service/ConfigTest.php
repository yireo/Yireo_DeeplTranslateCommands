<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Service;

use Magento\Config\Model\Config\TypePool;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Config\Config;

class ConfigTest extends TestCase
{
    public function testApiKeyIsMarkedAsSensitive(): void
    {
        $typePool = Bootstrap::getObjectManager()->get(TypePool::class);

        $this->assertTrue($typePool->isPresent('yireo_deepl_translate/general/api_key', TypePool::TYPE_SENSITIVE));
    }

    /**
     * @magentoAppIsolation enabled
     */
    public function testEncryptedApiKeyIsDecrypted(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $encrypted = $objectManager->get(EncryptorInterface::class)->encrypt('deepl-secret');
        $this->assertNotSame('deepl-secret', $encrypted);

        $objectManager->get(MutableScopeConfigInterface::class)
            ->setValue('yireo_deepl_translate/general/api_key', $encrypted);

        $this->assertSame('deepl-secret', $objectManager->create(Config::class)->getApiKey());
    }

    /**
     * @magentoConfigFixture default/yireo_deepl_translate/product/attributes name,description
     * @magentoConfigFixture default/yireo_deepl_translate/cms_block/fields content
     */
    public function testReadsMultiselectValues(): void
    {
        $config = Bootstrap::getObjectManager()->create(Config::class);

        $this->assertSame(['name', 'description'], $config->getProductAttributes());
        $this->assertSame(['content'], $config->getCmsBlockFields());
        $this->assertSame([], $config->getCategoryAttributes());
    }
}
