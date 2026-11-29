<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Unit\Source;

use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Source\CmsBlockFields;
use Yireo\DeeplTranslateCommands\Source\CmsPageFields;

class CmsFieldsTest extends TestCase
{
    public function testPageOptions(): void
    {
        $this->assertSame(
            ['title', 'content', 'content_heading', 'meta_title', 'meta_description', 'meta_keywords'],
            array_column((new CmsPageFields())->toOptionArray(), 'value')
        );
    }

    public function testBlockOptions(): void
    {
        $this->assertSame(['title', 'content'], array_column((new CmsBlockFields())->toOptionArray(), 'value'));
    }

    public function testPageFilterDropsUnknownFieldsAndMarksContentAsHtml(): void
    {
        $this->assertSame(
            ['title' => false, 'content' => true, 'meta_description' => false],
            (new CmsPageFields())->filter(['title', 'identifier', 'content', 'custom_theme', 'meta_description'])
        );
    }

    public function testBlockFilterDropsUnknownFieldsAndMarksContentAsHtml(): void
    {
        $this->assertSame(
            ['content' => true, 'title' => false],
            (new CmsBlockFields())->filter(['content', 'identifier', 'title', 'meta_title'])
        );
    }
}
