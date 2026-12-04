<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Tests\Functional\Persistence;

use OliverKlee\Oelib\Domain\Model\GermanZipCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(GermanZipCode::class)]
final class GermanZipCodeTest extends FunctionalTestCase
{
    private const FIXTURES_PATH = __DIR__ . '/Fixtures/GermanZipCode';

    protected array $testExtensionsToLoad = ['oliverklee/oelib'];

    private PersistenceManagerInterface $persistenceManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->persistenceManager = $this->get(PersistenceManagerInterface::class);
    }

    #[Test]
    public function canBeReadFromTheDatabase(): void
    {
        $this->importCSVDataSet(self::FIXTURES_PATH . '/ZipCode.csv');

        $model = $this->persistenceManager->getObjectByIdentifier(9000, GermanZipCode::class);

        self::assertInstanceOf(GermanZipCode::class, $model);
    }

    #[Test]
    public function mapsAllScalarData(): void
    {
        $this->importCSVDataSet(self::FIXTURES_PATH . '/ZipCode.csv');

        $model = $this->persistenceManager->getObjectByIdentifier(9000, GermanZipCode::class);
        self::assertInstanceOf(GermanZipCode::class, $model);

        self::assertSame('01067', $model->getZipCode());
        self::assertSame('Dresden', $model->getCityName());
        self::assertEqualsWithDelta(13.721068, $model->getLongitude(), 0.000001);
        self::assertEqualsWithDelta(51.060036, $model->getLatitude(), 0.000001);
    }
}
