<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Unit\Source;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Service\AttributeFilter;
use Yireo\DeeplTranslateCommands\Source\CategoryAttributes;
use Yireo\DeeplTranslateCommands\Source\ProductAttributes;

class AttributeOptionsTest extends TestCase
{
    public function testProductOptionsAreLabelledAndSorted(): void
    {
        $source = new ProductAttributes($this->createAttributeFilter(Product::ENTITY));

        $this->assertSame([
            ['value' => 'description', 'label' => 'Description (description)'],
            ['value' => 'name', 'label' => 'Name (name)'],
            ['value' => 'custom_code', 'label' => 'custom_code'],
        ], $source->toOptionArray());
    }

    public function testCategoryOptionsUseCategoryEntity(): void
    {
        $source = new CategoryAttributes($this->createAttributeFilter(Category::ENTITY));

        $this->assertSame(
            ['description', 'name', 'custom_code'],
            array_column($source->toOptionArray(), 'value')
        );
    }

    private function createAttributeFilter(string $entityType): AttributeFilter
    {
        $attributeFilter = $this->createMock(AttributeFilter::class);
        $attributeFilter->expects($this->once())->method('getAllowedAttributes')->with($entityType)->willReturn([
            'name' => $this->createAttribute('Name'),
            'description' => $this->createAttribute('Description'),
            'custom_code' => $this->createAttribute(''),
        ]);

        return $attributeFilter;
    }

    private function createAttribute(string $label): Attribute
    {
        $attribute = $this->getMockBuilder(Attribute::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getDefaultFrontendLabel'])
            ->getMock();
        $attribute->method('getDefaultFrontendLabel')->willReturn($label);

        return $attribute;
    }
}
