<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Unit\Service;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Yireo\DeeplTranslateCommands\Service\LocaleMapper;

class LocaleMapperTest extends TestCase
{
    public function testMapsTargetLanguages(): void
    {
        $mapper = new LocaleMapper();
        $this->assertSame('DE', $mapper->mapLocaleToDeeplLanguage('de_DE'));
        $this->assertSame('EN-GB', $mapper->mapLocaleToDeeplLanguage('en_GB'));
        $this->assertSame('EN-US', $mapper->mapLocaleToDeeplLanguage('en_CA'));
        $this->assertSame('PT-BR', $mapper->mapLocaleToDeeplLanguage('pt_BR'));
        $this->assertSame('ZH-HANS', $mapper->mapLocaleToDeeplLanguage('zh_Hans_CN'));
    }

    /**
     * @dataProvider getTargetLocales
     */
    public function testMapsAllRegionalAndFallbackLocales(string $locale, string $expected): void
    {
        $this->assertSame($expected, (new LocaleMapper())->mapLocaleToDeeplLanguage($locale));
    }

    public static function getTargetLocales(): array
    {
        return [
            ['en_US', 'EN-US'],
            ['en_GB', 'EN-GB'],
            ['en_AU', 'EN-GB'],
            ['en_NZ', 'EN-GB'],
            ['en_IE', 'EN-GB'],
            ['en_CA', 'EN-US'],
            ['pt_BR', 'PT-BR'],
            ['pt_PT', 'PT-PT'],
            ['pt_AO', 'PT-PT'],
            ['zh_Hans_CN', 'ZH-HANS'],
            ['zh_Hant_TW', 'ZH-HANT'],
            ['nl_BE', 'NL'],
            ['nb_NO', 'NB'],
            ['uk_UA', 'UK'],
        ];
    }

    public function testRejectsUnmappedChineseVariant(): void
    {
        $this->expectException(LocalizedException::class);
        (new LocaleMapper())->mapLocaleToDeeplLanguage('zh_Hant_HK');
    }

    public function testRejectsUnsupportedTargetLanguage(): void
    {
        $this->expectException(LocalizedException::class);
        (new LocaleMapper())->mapLocaleToDeeplLanguage('xx_XX');
    }

    public function testMapsSourceLanguages(): void
    {
        $mapper = new LocaleMapper();
        $this->assertSame('EN', $mapper->mapLocaleToDeeplSourceLanguage('en_US'));
        $this->assertSame('NL', $mapper->mapLocaleToDeeplSourceLanguage('nl_NL'));
        $this->assertSame('ZH', $mapper->mapLocaleToDeeplSourceLanguage('zh_Hans_CN'));
    }

    public function testRejectsUnsupportedSourceLanguage(): void
    {
        $this->expectException(LocalizedException::class);
        (new LocaleMapper())->mapLocaleToDeeplSourceLanguage('xx_XX');
    }

    public function testRejectsEmptySourceLocale(): void
    {
        $this->expectException(LocalizedException::class);
        (new LocaleMapper())->mapLocaleToDeeplSourceLanguage('');
    }
}
