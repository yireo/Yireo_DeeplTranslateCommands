<?php
declare(strict_types=1);

namespace Yireo\DeeplTranslateCommands\Test\Unit\Console\Command;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\DeeplTranslateCommands\Config\Config;
use Yireo\DeeplTranslateCommands\Console\Command\TranslateProductsCommand;
use Yireo\DeeplTranslateCommands\Console\OutputSanitizer;
use Yireo\DeeplTranslateCommands\Exception\CharacterLimitReachedException;
use Yireo\DeeplTranslateCommands\Service\TargetStoreResolver;
use Yireo\DeeplTranslateCommands\Service\TranslationService;
use Yireo\DeeplTranslateCommands\Service\TranslationTarget;
use Yireo\DeeplTranslateCommands\Translator\ProductTranslator;

class TranslateProductsCommandTest extends TestCase
{
    private ProductTranslator&MockObject $productTranslator;
    private TranslationService&MockObject $translationService;

    protected function setUp(): void
    {
        $this->productTranslator = $this->createMock(ProductTranslator::class);
        $this->translationService = $this->createMock(TranslationService::class);
    }

    public function testReportsBatchesAndSummary(): void
    {
        $this->productTranslator->expects($this->exactly(3))->method('translate')
            ->with($this->anything(), 5, 'EN', 'DE', false, $this->anything(), true);
        $this->translationService->expects($this->once())->method('setCharacterLimit')->with(100);
        $this->translationService->method('getCharactersSent')->willReturn(42);

        $tester = $this->createTester([1, 2, 3]);
        $exitCode = $tester->execute(
            ['store_code' => 'de', '--batch-size' => '2', '--max-chars' => '100', '--force' => true],
            ['interactive' => false]
        );

        $display = $tester->getDisplay();
        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('Found 3 products to translate.', $display);
        $this->assertSame(1, substr_count($display, '--- Batch of 2 completed ---'));
        $this->assertStringContainsString('3/3 products processed. 0 failed.', $display);
        $this->assertStringContainsString('Characters sent to DeepL: 42', $display);
    }

    public function testContinuesAfterFailureAndReturnsFailure(): void
    {
        $this->productTranslator->expects($this->exactly(3))->method('translate')
            ->willReturnCallback(function (int $productId): void {
                if ($productId === 2) {
                    throw new RuntimeException('Broken <info>product</info>');
                }
            });

        $tester = $this->createTester([1, 2, 3]);
        $exitCode = $tester->execute(['store_code' => 'de'], ['interactive' => false]);

        $display = $tester->getDisplay();
        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Failed: Broken <info>product</info>', $display);
        $this->assertStringContainsString('2/3 products processed. 1 failed.', $display);
    }

    public function testStopsWhenCharacterLimitIsReached(): void
    {
        $this->productTranslator->expects($this->exactly(2))->method('translate')
            ->willReturnCallback(function (int $productId): void {
                if ($productId === 2) {
                    throw new CharacterLimitReachedException(__('Character limit of 10 reached'));
                }
            });

        $tester = $this->createTester([1, 2, 3]);
        $exitCode = $tester->execute(['store_code' => 'de', '--max-chars' => '10'], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Character limit of 10 reached', $tester->getDisplay());
        $this->assertStringContainsString('1/3 products processed. 0 failed.', $tester->getDisplay());
    }

    public function testAbortsWhenConfirmationIsDenied(): void
    {
        $this->productTranslator->expects($this->never())->method('translate');

        $tester = $this->createTester([1, 2]);
        $tester->setInputs(['n']);
        $exitCode = $tester->execute(['store_code' => 'de']);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringContainsString('Translate 2 products into store view "de"', $tester->getDisplay());
        $this->assertStringContainsString('Aborted.', $tester->getDisplay());
    }

    public function testTranslatesWhenConfirmed(): void
    {
        $this->productTranslator->expects($this->exactly(2))->method('translate');

        $tester = $this->createTester([1, 2]);
        $tester->setInputs(['y']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['store_code' => 'de']));
    }

    public function testDryRunDoesNotAskAndDoesNotReportCharacters(): void
    {
        $this->productTranslator->expects($this->once())->method('translate')
            ->with(1, 5, 'EN', 'DE', true, $this->anything(), false);

        $tester = $this->createTester([1]);
        $exitCode = $tester->execute(['store_code' => 'de', '--dry-run' => true]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $this->assertStringNotContainsString('Translate 1 products', $tester->getDisplay());
        $this->assertStringNotContainsString('Characters sent to DeepL', $tester->getDisplay());
    }

    public function testReturnsFailureWhenDisabled(): void
    {
        $this->productTranslator->expects($this->never())->method('translate');

        $tester = $this->createTester([1], false);
        $exitCode = $tester->execute(['store_code' => 'de'], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('DeepL Translate is disabled', $tester->getDisplay());
    }

    public function testReturnsFailureWhenTargetStoreIsInvalid(): void
    {
        $this->productTranslator->expects($this->never())->method('translate');

        $resolver = $this->createMock(TargetStoreResolver::class);
        $resolver->method('resolve')->willThrowException(new LocalizedException(__('Store view "de" is not active.')));

        $tester = $this->createTester([1], true, $resolver);
        $exitCode = $tester->execute(['store_code' => 'de'], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Store view "de" is not active.', $tester->getDisplay());
    }

    private function createTester(
        array $productIds,
        bool $enabled = true,
        ?TargetStoreResolver $resolver = null
    ): CommandTester {
        $appState = $this->createMock(State::class);
        $appState->method('getAreaCode')->willReturn('adminhtml');

        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn($enabled);

        if ($resolver === null) {
            $resolver = $this->createMock(TargetStoreResolver::class);
            $resolver->method('resolve')->with('de')
                ->willReturn(new TranslationTarget(5, 'de', 'en_US', 'EN', 'de_DE', 'DE'));
        }

        $collection = $this->createMock(Collection::class);
        $collection->method('getAllIds')->willReturn($productIds);
        $collectionFactory = $this->createMock(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $command = new TranslateProductsCommand(
            $appState,
            $config,
            $resolver,
            new OutputSanitizer(),
            $this->translationService,
            $this->productTranslator,
            $collectionFactory
        );
        $command->setApplication(new Application());

        return new CommandTester($command);
    }
}
