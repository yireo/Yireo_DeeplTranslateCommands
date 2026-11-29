<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Unit\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Config\Config;

class ConfigTest extends TestCase
{
    public function testIsEnabled(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->with('yireo_deepl_translate/general/enabled')->willReturn(true);

        $this->assertTrue((new Config($scopeConfig, $this->createMock(EncryptorInterface::class)))->isEnabled());
    }

    public function testDecryptsApiKey(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->once())->method('decrypt')->with('encrypted')->willReturn('secret');

        $config = new Config($this->createScopeConfig(['yireo_deepl_translate/general/api_key' => 'encrypted']), $encryptor);

        $this->assertSame('secret', $config->getApiKey());
    }

    public function testEmptyApiKeyIsNotDecrypted(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->never())->method('decrypt');

        $this->assertSame('', (new Config($this->createScopeConfig([]), $encryptor))->getApiKey());
    }

    public function testSplitsMultiselectValues(): void
    {
        $config = new Config($this->createScopeConfig([
            'yireo_deepl_translate/product/attributes' => 'name, description,,meta_title ',
            'yireo_deepl_translate/category/attributes' => 'name',
            'yireo_deepl_translate/cms_page/fields' => 'title,content',
            'yireo_deepl_translate/cms_block/fields' => 'content',
        ]), $this->createMock(EncryptorInterface::class));

        $this->assertSame(['name', 'description', 'meta_title'], array_values($config->getProductAttributes()));
        $this->assertSame(['name'], $config->getCategoryAttributes());
        $this->assertSame(['title', 'content'], $config->getCmsPageFields());
        $this->assertSame(['content'], $config->getCmsBlockFields());
    }

    public function testEmptyMultiselectReturnsEmptyArray(): void
    {
        $config = new Config($this->createScopeConfig([]), $this->createMock(EncryptorInterface::class));

        $this->assertSame([], $config->getProductAttributes());
        $this->assertSame([], $config->getCmsBlockFields());
    }

    private function createScopeConfig(array $values): ScopeConfigInterface
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn(string $path) => $values[$path] ?? null);

        return $scopeConfig;
    }
}
