<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Service;

use DeepL\DeepLClient;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Service\DeeplClientFactory;

class DeeplClientFactoryTest extends TestCase
{
    /**
     * @magentoAppIsolation enabled
     */
    public function testCreatesClientFromEncryptedApiKey(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $encrypted = $objectManager->get(EncryptorInterface::class)->encrypt('00000000-0000-0000-0000-000000000000:fx');
        $objectManager->get(MutableScopeConfigInterface::class)->setValue(
            'yireo_deepl_translate/general/api_key',
            $encrypted
        );
        $objectManager->get(MutableScopeConfigInterface::class)->setValue(
            'yireo_deepl_translate/general/api_key',
            $encrypted,
            ScopeInterface::SCOPE_STORE
        );

        $this->assertInstanceOf(DeepLClient::class, $objectManager->create(DeeplClientFactory::class)->create());
    }
}
