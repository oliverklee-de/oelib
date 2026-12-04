<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Tests\Functional\ViewHelpers;

use OliverKlee\Oelib\ViewHelpers\PriceViewHelper;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * @covers \OliverKlee\Oelib\ViewHelpers\PriceViewHelper
 */
class PriceViewHelperTest extends FunctionalTestCase
{
    private const FIXTURES_PATH = __DIR__ . '/Fixtures';

    protected array $testExtensionsToLoad = ['oliverklee/oelib', 'sjbr/static-info-tables'];

    protected array $coreExtensionsToLoad = ['typo3/cms-extensionmanager'];

    private PriceViewHelper $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importStaticData();

        $this->subject = new PriceViewHelper();
    }

    /**
     * Imports static records - but only if they aren't already available as static data.
     */
    private function importStaticData(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('static_currencies');
        if ($connection->count('*', 'static_currencies', []) === 0) {
            $this->importCSVDataSet(self::FIXTURES_PATH . '/Currencies.csv');
        }
    }

    #[Test]
    public function renderAfterSettingAnInvalidCurrencyUsesDecimalPointAndTwoDecimalDigits(): void
    {
        $this->subject->setValue(12345.678);
        $this->subject->setCurrencyFromIsoAlpha3Code('FOO');

        self::assertSame(
            '12345.68',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithLeftSymbolRendersCurrencySymbolLeftOfPrice(): void
    {
        $this->subject->setValue(123.45);
        $this->subject->setCurrencyFromIsoAlpha3Code('EUR');

        self::assertSame(
            '€ 123,45',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithRightSymbolRendersCurrencySymbolRightOfPrice(): void
    {
        $this->subject->setValue(123.45);
        $this->subject->setCurrencyFromIsoAlpha3Code('CZK');

        self::assertSame(
            '123,45 Kč',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithoutDecimalDigitsReturnsPriceWithoutDecimalDigits(): void
    {
        $this->subject->setValue(123.45);
        $this->subject->setCurrencyFromIsoAlpha3Code('CLP');

        self::assertSame(
            '$ 123',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithOneDecimalDigitReturnsPriceWithOneDecimalDigit(): void
    {
        $this->subject->setValue(123.45);
        $this->subject->setCurrencyFromIsoAlpha3Code('MGA');

        self::assertSame(
            '123,5',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithTwoDecimalDigitsReturnsPriceWithTwoDecimalDigits(): void
    {
        $this->subject->setValue(123.45);
        $this->subject->setCurrencyFromIsoAlpha3Code('EUR');

        self::assertSame(
            '€ 123,45',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithCommaAsDecimalSeparatorReturnsPriceWithCommaAsDecimalSeparator(): void
    {
        $this->subject->setValue(123.45);
        $this->subject->setCurrencyFromIsoAlpha3Code('EUR');

        self::assertSame(
            '€ 123,45',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithPointAsDecimalSeparatorReturnsPriceWithPointAsDecimalSeparator(): void
    {
        $this->subject->setValue(123.45);
        $this->subject->setCurrencyFromIsoAlpha3Code('USD');

        self::assertSame(
            '$ 123.45',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithPointAsThousandsSeparatorReturnsPriceWithPointAsThousandsSeparator(): void
    {
        $this->subject->setValue(1234.56);
        $this->subject->setCurrencyFromIsoAlpha3Code('EUR');

        self::assertSame(
            '€ 1.234,56',
            $this->subject->render(),
        );
    }

    #[Test]
    public function renderForCurrencyWithCommaAsThousandsSeparatorReturnsPriceWithCommaAsThousandsSeparator(): void
    {
        $this->subject->setValue(1234.56);
        $this->subject->setCurrencyFromIsoAlpha3Code('USD');

        self::assertSame(
            '$ 1,234.56',
            $this->subject->render(),
        );
    }
}
