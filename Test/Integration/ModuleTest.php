<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration;

use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\Console\CommandListInterface;
use Magento\Framework\Validator\HTML\WYSIWYGValidatorInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Yireo\DeeplTranslateCommands\Service\ContentGuard;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsEnabled;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegistered;

/**
 * @magentoAppArea adminhtml
 */
class ModuleTest extends TestCase
{
    use AssertModuleIsEnabled;
    use AssertModuleIsRegistered;

    public function testModuleIsEnabled(): void
    {
        $this->assertModuleIsRegistered('Yireo_DeeplTranslateCommands');
        $this->assertModuleIsEnabled('Yireo_DeeplTranslateCommands');
    }

    public function testCommandsAreRegistered(): void
    {
        $names = array_map(
            fn($command) => $command->getName(),
            Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands()
        );

        foreach (['product', 'products', 'category', 'categories', 'cms-page', 'cms-pages', 'cms-block', 'cms-blocks'] as $type) {
            $this->assertContains('deepl:translate:' . $type, $names);
        }
    }

    public function testContentGuardUsesDefaultWysiwygValidator(): void
    {
        $guard = Bootstrap::getObjectManager()->create(ContentGuard::class);
        $validator = (new ReflectionProperty(ContentGuard::class, 'wysiwygValidator'))->getValue($guard);

        $this->assertInstanceOf(WYSIWYGValidatorInterface::class, $validator);
        $this->assertSame(
            get_class(Bootstrap::getObjectManager()->get('DefaultWYSIWYGValidator')),
            get_class($validator)
        );
    }

    public function testSystemConfigurationFieldsExist(): void
    {
        $structure = Bootstrap::getObjectManager()->get(Structure::class);

        $apiKey = $structure->getElement('yireo_deepl_translate/general/api_key');
        $this->assertInstanceOf(Field::class, $apiKey);
        $this->assertSame('obscure', $apiKey->getType());

        foreach ([
            'yireo_deepl_translate/general/enabled',
            'yireo_deepl_translate/product/attributes',
            'yireo_deepl_translate/category/attributes',
            'yireo_deepl_translate/cms_page/fields',
            'yireo_deepl_translate/cms_block/fields',
        ] as $path) {
            $this->assertInstanceOf(Field::class, $structure->getElement($path), $path);
        }
    }

    public function testAclResourceExists(): void
    {
        $acl = Bootstrap::getObjectManager()->get(AclBuilder::class)->getAcl();

        $this->assertTrue($acl->hasResource('Yireo_DeeplTranslateCommands::config'));
    }
}
