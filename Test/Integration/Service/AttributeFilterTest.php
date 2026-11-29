<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Integration\Service;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Service\AttributeFilter;

class AttributeFilterTest extends TestCase
{
    public function testProductAttributesAreFilteredWithHtmlFlag(): void
    {
        $fields = $this->getFilter()->filter(
            Product::ENTITY,
            ['name', 'description', 'short_description', 'meta_description', 'sku', 'url_key', 'price', 'status']
        );

        $this->assertSame(false, $fields['name']);
        $this->assertSame(true, $fields['description']);
        $this->assertSame(true, $fields['short_description']);
        $this->assertSame(false, $fields['meta_description']);
        $this->assertArrayNotHasKey('sku', $fields);
        $this->assertArrayNotHasKey('url_key', $fields);
        $this->assertArrayNotHasKey('price', $fields);
        $this->assertArrayNotHasKey('status', $fields);
    }

    public function testCategoryAttributesAreFilteredWithHtmlFlag(): void
    {
        $fields = $this->getFilter()->filter(
            Category::ENTITY,
            ['name', 'description', 'meta_title', 'url_key', 'url_path', 'is_active']
        );

        $this->assertSame(['name' => false, 'description' => true, 'meta_title' => false], $fields);
    }

    private function getFilter(): AttributeFilter
    {
        return Bootstrap::getObjectManager()->get(AttributeFilter::class);
    }
}
