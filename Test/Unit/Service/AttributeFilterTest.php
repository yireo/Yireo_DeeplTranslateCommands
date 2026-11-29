<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Unit\Service;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute as EavAttribute;
use Magento\Eav\Model\Entity\Type;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Service\AttributeFilter;

class AttributeFilterTest extends TestCase
{
    public function testAllowsStoreScopedTextAttribute(): void
    {
        $this->assertTrue($this->createFilter()->isAllowed($this->createAttribute('name')));
    }

    /**
     * @dataProvider getBlockedCodes
     */
    public function testBlocksSensitiveAttributeCodes(string $code): void
    {
        $this->assertFalse($this->createFilter()->isAllowed($this->createAttribute($code)));
    }

    public static function getBlockedCodes(): array
    {
        return [['sku'], ['url_key'], ['url_path'], ['page_layout'], ['custom_layout_update'], ['custom_layout_update_file']];
    }

    public function testBlocksGlobalAndWebsiteAttributes(): void
    {
        $filter = $this->createFilter();
        $this->assertFalse($filter->isAllowed($this->createAttribute('foo', scope: ScopedAttributeInterface::SCOPE_GLOBAL)));
        $this->assertFalse($filter->isAllowed($this->createAttribute('foo', scope: ScopedAttributeInterface::SCOPE_WEBSITE)));
    }

    public function testBlocksStaticSelectAndInvisibleAttributes(): void
    {
        $filter = $this->createFilter();
        $this->assertFalse($filter->isAllowed($this->createAttribute('foo', backendType: 'static')));
        $this->assertFalse($filter->isAllowed($this->createAttribute('foo', input: 'select')));
        $this->assertFalse($filter->isAllowed($this->createAttribute('foo', visible: false)));
    }

    public function testIsHtml(): void
    {
        $filter = $this->createFilter();
        $this->assertTrue($filter->isHtml($this->createAttribute('description', input: 'textarea', wysiwyg: true)));
        $this->assertFalse($filter->isHtml($this->createAttribute('meta_description', input: 'textarea')));
        $this->assertFalse($filter->isHtml($this->createAttribute('name', wysiwyg: true)));
        $this->assertTrue($filter->isHtml($this->createAttribute('short_description', input: 'textarea', htmlAllowed: true)));
    }

    public function testGetAllowedAttributesOnlyReturnsAllowedCatalogAttributes(): void
    {
        $filter = new AttributeFilter($this->createEavConfig([
            $this->createAttribute('name'),
            $this->createAttribute('sku'),
            $this->createAttribute('color', input: 'select'),
            $this->createMock(EavAttribute::class),
            $this->createAttribute('description', input: 'textarea', wysiwyg: true),
        ]));

        $this->assertSame(['name', 'description'], array_keys($filter->getAllowedAttributes('catalog_product')));
    }

    public function testFilterKeepsConfiguredOrderAndHtmlFlag(): void
    {
        $filter = new AttributeFilter($this->createEavConfig([
            $this->createAttribute('name'),
            $this->createAttribute('sku'),
            $this->createAttribute('description', input: 'textarea', wysiwyg: true),
        ]));

        $this->assertSame(
            ['description' => true, 'name' => false],
            $filter->filter('catalog_product', ['description', 'sku', 'unknown', 'name'])
        );
    }

    private function createEavConfig(array $attributes): EavConfig
    {
        $entityType = $this->createMock(Type::class);
        $entityType->method('getEntityTypeId')->willReturn(4);

        $eavConfig = $this->createMock(EavConfig::class);
        $eavConfig->method('getEntityType')->with('catalog_product')->willReturn($entityType);
        $eavConfig->method('getEntityAttributes')->with(4)->willReturn($attributes);

        return $eavConfig;
    }

    private function createFilter(): AttributeFilter
    {
        return new AttributeFilter($this->createMock(EavConfig::class));
    }

    private function createAttribute(
        string $code,
        string $input = 'text',
        int $scope = ScopedAttributeInterface::SCOPE_STORE,
        string $backendType = 'varchar',
        bool $visible = true,
        bool $wysiwyg = false,
        bool $htmlAllowed = false
    ): Attribute {
        $attribute = $this->getMockBuilder(Attribute::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'getAttributeCode',
                'getFrontendInput',
                'getIsGlobal',
                'getBackendType',
                'getIsVisible',
                'getIsWysiwygEnabled',
                'getIsHtmlAllowedOnFront',
            ])
            ->getMock();
        $attribute->method('getAttributeCode')->willReturn($code);
        $attribute->method('getFrontendInput')->willReturn($input);
        $attribute->method('getIsGlobal')->willReturn($scope);
        $attribute->method('getBackendType')->willReturn($backendType);
        $attribute->method('getIsVisible')->willReturn($visible);
        $attribute->method('getIsWysiwygEnabled')->willReturn($wysiwyg);
        $attribute->method('getIsHtmlAllowedOnFront')->willReturn($htmlAllowed);

        return $attribute;
    }
}
