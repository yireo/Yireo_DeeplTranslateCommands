<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Unit\Service;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Config\Config;
use Yireo\DeeplTranslateCommands\Service\DeeplClientFactory;

class DeeplClientFactoryTest extends TestCase
{
    public function testRejectsMissingApiKey(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getApiKey')->willReturn('');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('API key is not configured');
        (new DeeplClientFactory($config))->create();
    }
}
