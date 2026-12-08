<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Tests\Functional\Testing;

use OliverKlee\Oelib\Testing\TestingFramework;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Cache\DataCollector\CacheDataCollector;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Controller\TypoScriptFrontendController;
use TYPO3\CMS\Frontend\Page\PageInformation;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * @covers \OliverKlee\Oelib\Testing\TestingFramework
 *
 * @phpstan-type DatabaseColumn string|int|float|bool|null
 * @phpstan-type DatabaseRow array<string, DatabaseColumn>
 */
final class TestingFrameworkTest extends FunctionalTestCase
{
    private const FIXTURES_PATH = __DIR__ . '/Fixtures';

    protected array $testExtensionsToLoad = ['oliverklee/oelib'];

    private TestingFramework $subject;

    protected function setUp(): void
    {
        $GLOBALS['TSFE'] = null;
        parent::setUp();

        $this->subject = $this->get(TestingFramework::class);
    }

    protected function tearDown(): void
    {
        $this->subject->cleanUpWithoutDatabase();
        parent::tearDown();
    }

    // Utility functions.

    /**
     * Returns the current front-end instance.
     */
    private function getFrontEndController(): TypoScriptFrontendController
    {
        return $GLOBALS['TSFE'];
    }

    private function getContext(): Context
    {
        return GeneralUtility::makeInstance(Context::class);
    }

    /**
     * Returns the sorting value of the relation between the local UID given by
     * the first parameter `$uidLocal` and the foreign UID given by the second
     * parameter `$uidForeign`.
     */
    private function getSortingOfRelation(int $uidLocal, int $uidForeign): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_oelib_test_article_mm');
        $result = $connection
            ->select(['*'], 'tx_oelib_test_article_mm', ['uid_local' => $uidLocal, 'uid_foreign' => $uidForeign]);
        /** @var DatabaseRow|false $data */
        $data = $result->fetchAssociative();
        self::assertIsArray($data);

        return (int)$data['sorting'];
    }

    #[Test]
    public function isAvailableFromTheContainer(): void
    {
        $instance = $this->get(TestingFramework::class);

        self::assertInstanceOf(TestingFramework::class, $instance);
    }

    #[Test]
    public function isNotShared(): void
    {
        $instance1 = $this->get(TestingFramework::class);
        $instance2 = $this->get(TestingFramework::class);

        self::assertNotSame($instance1, $instance2);
    }

    // Tests regarding createRecord()
    #[Test]
    public function createRecordOnValidTableWithNoData(): void
    {
        self::assertNotSame(
            0,
            $this->subject->createRecord('tx_oelib_test', []),
        );
    }

    #[Test]
    public function createRecordWithValidData(): void
    {
        $title = 'TEST record';
        $uid = $this->subject->createRecord(
            'tx_oelib_test',
            [
                'title' => $title,
            ],
        );
        self::assertNotSame(
            0,
            $uid,
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_oelib_test');
        $result = $connection->select(['*'], 'tx_oelib_test', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame($title, $row['title']);
    }

    #[Test]
    public function createRecordWithUidFails(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The column "uid" must not be set in $recordData.');

        $this->subject->createRecord(
            'tx_oelib_test',
            ['uid' => 99999],
        );
    }

    #[Test]
    public function createRecordCanCreateHiddenRecord(): void
    {
        $uid = $this->subject->createRecord('tx_oelib_test', ['hidden' => 1]);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_oelib_test');
        $query = 'SELECT COUNT(*) as count from tx_oelib_test WHERE uid = :uid AND hidden = :hidden';
        $queryResult = $connection->executeQuery($query, ['uid' => $uid, 'hidden' => 1]);
        $row = $queryResult->fetchAssociative();
        self::assertIsArray($row);
        self::assertSame(1, (int)$row['count']);
    }

    #[Test]
    public function createRecordCanCreateDeletedRecord(): void
    {
        $uid = $this->subject->createRecord('tx_oelib_test', ['deleted' => 1]);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_oelib_test');
        // We cannot use `$connection->count()` here because it automatically ignores hidden or deleted records.
        $query = 'SELECT COUNT(*) as count from tx_oelib_test WHERE uid = :uid AND deleted = :deleted';
        $queryResult = $connection->executeQuery($query, ['uid' => $uid, 'deleted' => 1]);
        $row = $queryResult->fetchAssociative();
        self::assertIsArray($row);
        self::assertSame(1, (int)$row['count']);
    }

    /**
     * @return bool[][]
     */
    public static function booleanDataProvider(): array
    {
        return [
            'false' => [false],
            'true' => [true],
        ];
    }

    #[Test]
    #[DataProvider('booleanDataProvider')]
    public function createRecordPersistsBooleansAsIntegers(bool $value): void
    {
        $this->subject->createRecord('tx_oelib_test', ['bool_data1' => $value]);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_oelib_test');
        self::assertSame(
            1,
            $connection->count('*', 'tx_oelib_test', ['bool_data1' => (int)$value]),
        );
    }

    // Tests regarding changeRecord()
    #[Test]
    public function changeRecordWithExistingRecord(): void
    {
        $uid = $this->subject->createRecord(
            'tx_oelib_test',
            ['title' => 'foo'],
        );

        $this->subject->changeRecord(
            'tx_oelib_test',
            $uid,
            ['title' => 'bar'],
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_oelib_test');
        $result = $connection->select(['*'], 'tx_oelib_test', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame('bar', $row['title']);
    }

    #[Test]
    public function changeRecordOnAllowedSystemTableForPages(): void
    {
        $pid = $this->subject->createFrontEndPage();

        $this->subject->changeRecord(
            'pages',
            $pid,
            ['title' => 'bar'],
        );

        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        self::assertSame(
            1,
            $connection->count('*', 'pages', ['uid' => $pid, 'title' => 'bar']),
        );
    }

    #[Test]
    public function changeRecordFailsWithUidZero(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The parameter $uid must not be zero.');
        // @phpstan-ignore-next-line We're testing for a contract violation here.
        $this->subject->changeRecord('tx_oelib_test', 0, ['title' => 'foo']);
    }

    #[Test]
    public function changeRecordFailsWithEmptyData(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The array with the new record data must not be empty.');
        $uid = $this->subject->createRecord('tx_oelib_test', []);

        // @phpstan-ignore-next-line We are explicitly checking for a contract violation here.
        $this->subject->changeRecord('tx_oelib_test', $uid, []);
    }

    #[Test]
    public function changeRecordFailsWithUidFieldInRecordData(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The parameter $recordData must not contain changes to the UID of a record.');
        $uid = $this->subject->createRecord('tx_oelib_test', []);

        $this->subject->changeRecord(
            'tx_oelib_test',
            $uid,
            ['uid' => '55742'],
        );
    }

    #[Test]
    #[DataProvider('booleanDataProvider')]
    public function changeRecordPersistsBooleansAsIntegers(bool $value): void
    {
        $uid = $this->subject->createRecord('tx_oelib_test');

        $this->subject->changeRecord('tx_oelib_test', $uid, ['bool_data1' => $value]);

        $connection = $this->getConnectionPool()->getConnectionForTable('tx_oelib_test');
        $count = $connection->count('*', 'tx_oelib_test', ['bool_data1' => (int)$value]);

        self::assertSame(1, $count);
    }

    // Tests regarding createRelation()
    #[Test]
    public function createRelationWithValidData(): void
    {
        $uidLocal = $this->subject->createRecord('tx_oelib_test');
        $uidForeign = $this->subject->createRecord('tx_oelib_test');

        $this->subject->createRelation(
            'tx_oelib_test_article_mm',
            $uidLocal,
            $uidForeign,
        );

        // Checks whether the record really exists.
        $relationConnection = $this->getConnectionPool()->getConnectionForTable('tx_oelib_test_article_mm');
        $count = $relationConnection->count(
            '*',
            'tx_oelib_test_article_mm',
            ['uid_local' => $uidLocal, 'uid_foreign' => $uidForeign],
        );
        self::assertSame(1, $count);
    }

    #[Test]
    public function createRelationWithZeroFirstUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('$uidLocal must be > 0, but is: 0');

        $uid = $this->subject->createRecord('tx_oelib_test');

        // @phpstan-ignore-next-line We're testing for a contract violation here.
        $this->subject->createRelation('tx_oelib_test_article_mm', 0, $uid);
    }

    #[Test]
    public function createRelationWithZeroSecondUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('$uidForeign must be > 0, but is: 0');

        $uid = $this->subject->createRecord('tx_oelib_test');

        // @phpstan-ignore-next-line We're testing for a contract violation here.
        $this->subject->createRelation('tx_oelib_test_article_mm', $uid, 0);
    }

    #[Test]
    public function createRelationWithNegativeFirstUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('$uidLocal must be > 0, but is: -1');

        $uid = $this->subject->createRecord('tx_oelib_test');

        // @phpstan-ignore-next-line We're testing for a contract violation here.
        $this->subject->createRelation('tx_oelib_test_article_mm', -1, $uid);
    }

    #[Test]
    public function createRelationWithNegativeSecondUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('$uidForeign must be > 0, but is: -1');

        $uid = $this->subject->createRecord('tx_oelib_test');

        // @phpstan-ignore-next-line We're testing for a contract violation here.
        $this->subject->createRelation('tx_oelib_test_article_mm', $uid, -1);
    }

    #[Test]
    public function createRelationWithAutomaticSorting(): void
    {
        $uidLocal = $this->subject->createRecord('tx_oelib_test');
        $uidForeign = $this->subject->createRecord('tx_oelib_test');
        $this->subject->createRelation(
            'tx_oelib_test_article_mm',
            $uidLocal,
            $uidForeign,
        );
        $previousSorting = $this->getSortingOfRelation($uidLocal, $uidForeign);
        self::assertGreaterThan(
            0,
            $previousSorting,
        );

        $uidForeign = $this->subject->createRecord('tx_oelib_test');
        $this->subject->createRelation(
            'tx_oelib_test_article_mm',
            $uidLocal,
            $uidForeign,
        );
        $nextSorting = $this->getSortingOfRelation($uidLocal, $uidForeign);
        self::assertSame(
            $previousSorting + 1,
            $nextSorting,
        );
    }

    // Tests regarding createRelationFromTca()
    #[Test]
    public function createRelationAndUpdateCounterIncreasesZeroValueCounterByOne(): void
    {
        $firstRecordUid = $this->subject->createRecord('tx_oelib_test');
        $secondRecordUid = $this->subject->createRecord('tx_oelib_test');

        $this->subject->createRelationAndUpdateCounter(
            'tx_oelib_test',
            $firstRecordUid,
            $secondRecordUid,
            'related_records',
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_oelib_test');
        $result = $connection->select(['*'], 'tx_oelib_test', ['uid' => $firstRecordUid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame(1, (int)$row['related_records']);
    }

    #[Test]
    public function createRelationAndUpdateCounterIncreasesNonZeroValueCounterToOne(): void
    {
        $firstRecordUid = $this->subject->createRecord(
            'tx_oelib_test',
            ['related_records' => 1],
        );
        $secondRecordUid = $this->subject->createRecord('tx_oelib_test');

        $this->subject->createRelationAndUpdateCounter(
            'tx_oelib_test',
            $firstRecordUid,
            $secondRecordUid,
            'related_records',
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_oelib_test');
        $result = $connection->select(['*'], 'tx_oelib_test', ['uid' => $firstRecordUid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame(2, (int)$row['related_records']);
    }

    #[Test]
    public function createRelationAndUpdateCounterCreatesRecordInRelationTable(): void
    {
        $firstRecordUid = $this->subject->createRecord('tx_oelib_test');
        $secondRecordUid = $this->subject->createRecord('tx_oelib_test');

        $this->subject->createRelationAndUpdateCounter(
            'tx_oelib_test',
            $firstRecordUid,
            $secondRecordUid,
            'related_records',
        );

        $relationConnection = $this->getConnectionPool()->getConnectionForTable('tx_oelib_test_article_mm');
        $count = $relationConnection->count('*', 'tx_oelib_test_article_mm', ['uid_local' => $firstRecordUid]);
        self::assertSame(1, $count);
    }

    #[Test]
    public function createRelationAndUpdateCounterWithBidirectionalRelationIncreasesCounter(): void
    {
        $firstRecordUid = $this->subject->createRecord('tx_oelib_test');
        $secondRecordUid = $this->subject->createRecord('tx_oelib_test');

        $this->subject->createRelationAndUpdateCounter(
            'tx_oelib_test',
            $firstRecordUid,
            $secondRecordUid,
            'bidirectional',
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_oelib_test');
        $result = $connection->select(['*'], 'tx_oelib_test', ['uid' => $firstRecordUid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame(1, (int)$row['bidirectional']);
    }

    #[Test]
    public function createRelationAndUpdateCounterWithBidirectionalIncreasesOppositeFieldCounterInForeignTable(): void
    {
        $firstRecordUid = $this->subject->createRecord('tx_oelib_test');
        $secondRecordUid = $this->subject->createRecord('tx_oelib_test');

        $this->subject->createRelationAndUpdateCounter(
            'tx_oelib_test',
            $firstRecordUid,
            $secondRecordUid,
            'bidirectional',
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('tx_oelib_test');
        $result = $connection->select(['*'], 'tx_oelib_test', ['uid' => $secondRecordUid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame(1, (int)$row['related_records']);
    }

    #[Test]
    public function createRelationAndUpdateCounterWithBidirectionalRelationCreatesRecordInRelationTable(): void
    {
        $firstRecordUid = $this->subject->createRecord('tx_oelib_test');
        $secondRecordUid = $this->subject->createRecord('tx_oelib_test');

        $this->subject->createRelationAndUpdateCounter(
            'tx_oelib_test',
            $firstRecordUid,
            $secondRecordUid,
            'bidirectional',
        );

        $relationConnection = $this->getConnectionPool()->getConnectionForTable('tx_oelib_test_article_mm');
        $count = $relationConnection->count(
            '*',
            'tx_oelib_test_article_mm',
            ['uid_local' => $secondRecordUid, 'uid_foreign' => $firstRecordUid],
        );
        self::assertSame(1, $count);
    }

    // Tests regarding cleanUpWithoutDatabase()
    #[Test]
    public function cleanUpWithoutDatabaseRestoresCurrentScriptAfterCreateFakeFrontEnd(): void
    {
        $previous = Environment::getCurrentScript();
        $this->subject->createFakeFrontEnd($this->subject->createFrontEndPage());

        $this->subject->cleanUpWithoutDatabase();

        self::assertSame($previous, Environment::getCurrentScript());
    }

    #[Test]
    public function cleanUpWithoutDatabaseUnsetsGlobalRequest(): void
    {
        $this->subject->createFakeFrontEnd($this->subject->createFrontEndPage());

        $this->subject->cleanUpWithoutDatabase();

        self::assertNull($GLOBALS['TYPO3_REQUEST'] ?? null);
    }

    // Tests regarding createFrontEndPage()
    #[Test]
    public function createFrontEndPageCreatesFrontEndPageAndReturnsItsUid(): void
    {
        $uid = $this->subject->createFrontEndPage();

        self::assertNotSame(0, $uid);
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        self::assertSame(1, $connection->count('*', 'pages', ['uid' => $uid]));
    }

    #[Test]
    public function createFrontEndPageByDefaultPopulatesSlugWithPageUid(): void
    {
        $uid = $this->subject->createFrontEndPage();
        self::assertNotSame(0, $uid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame('/' . $uid, $row['slug']);
    }

    #[Test]
    public function createFrontEndPageSavesPageWithProvidedData(): void
    {
        $title = 'Test page';
        $uid = $this->subject->createFrontEndPage(0, ['title' => $title]);
        self::assertNotSame(0, $uid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame($title, $row['title']);
    }

    #[Test]
    public function createFrontEndPageCanUseSlugFromProvidedData(): void
    {
        $slug = '/home';
        $uid = $this->subject->createFrontEndPage(0, ['slug' => $slug]);
        self::assertNotSame(0, $uid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame($slug, $row['slug']);
    }

    #[Test]
    public function createFrontEndPageSetsPageDocumentType(): void
    {
        $uid = $this->subject->createFrontEndPage();
        self::assertNotSame(0, $uid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame(1, (int)$row['doktype']);
    }

    #[Test]
    public function createFrontEndPageByDefaultCreatesPageOnRootPage(): void
    {
        $uid = $this->subject->createFrontEndPage();
        self::assertNotSame(0, $uid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame(0, (int)$row['pid']);
    }

    #[Test]
    public function createFrontEndPageCanCreatePageOnOtherPage(): void
    {
        $parentUid = $this->subject->createFrontEndPage();
        $uid = $this->subject->createFrontEndPage($parentUid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame($parentUid, (int)$row['pid']);
    }

    #[Test]
    public function frontEndPageHasNoTitleByDefault(): void
    {
        $uid = $this->subject->createFrontEndPage();

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame('', $row['title']);
    }

    // Tests regarding createSystemFolder()
    #[Test]
    public function systemFolderCanBeCreated(): void
    {
        $uid = $this->subject->createSystemFolder();

        self::assertNotSame(0, $uid);

        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        self::assertSame(1, $connection->count('*', 'pages', ['uid' => $uid]));
    }

    #[Test]
    public function createSystemFolderSetsCorrectDocumentType(): void
    {
        $uid = $this->subject->createSystemFolder();
        self::assertNotSame(0, $uid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame(254, (int)$row['doktype']);
    }

    #[Test]
    public function systemFolderWillBeCreatedOnRootPage(): void
    {
        $uid = $this->subject->createSystemFolder();

        self::assertNotSame(0, $uid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame(0, (int)$row['pid']);
    }

    #[Test]
    public function systemFolderCanBeCreatedOnOtherPage(): void
    {
        $parent = $this->subject->createSystemFolder();
        $uid = $this->subject->createSystemFolder($parent);
        self::assertNotSame(0, $uid);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame($parent, (int)$row['pid']);
    }

    #[Test]
    public function systemFolderHasNoTitleByDefault(): void
    {
        $uid = $this->subject->createSystemFolder();

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('pages');
        $result = $connection->select(['*'], 'pages', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame('', $row['title']);
    }

    // Tests regarding createFrontEndUserGroup()
    #[Test]
    public function frontEndUserGroupMustHaveNoZeroUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The column "uid" must not be set in $recordData.');

        $this->subject->createFrontEndUserGroup(['uid' => 0]);
    }

    #[Test]
    public function frontEndUserGroupMustHaveNoNonZeroUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The column "uid" must not be set in $recordData.');

        $this->subject->createFrontEndUserGroup(['uid' => 99999]);
    }

    #[Test]
    public function frontEndUserGroupCanBeCreated(): void
    {
        $uid = $this->subject->createFrontEndUserGroup();

        self::assertNotSame(0, $uid);
        $connection = $this->getConnectionPool()->getConnectionForTable('fe_groups');
        self::assertSame(1, $connection->count('*', 'fe_groups', ['uid' => $uid]));
    }

    #[Test]
    public function frontEndUserGroupHasNoTitleByDefault(): void
    {
        $uid = $this->subject->createFrontEndUserGroup();

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('fe_groups');
        $result = $connection->select(['*'], 'fe_groups', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame('', $row['title']);
    }

    #[Test]
    public function frontEndUserGroupCanHaveTitle(): void
    {
        $uid = $this->subject->createFrontEndUserGroup(['title' => 'Test title']);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('fe_groups');
        $result = $connection->select(['*'], 'fe_groups', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame('Test title', $row['title']);
    }

    // Tests regarding createFrontEndUser()
    #[Test]
    public function frontEndUserCanBeCreated(): void
    {
        $uid = $this->subject->createFrontEndUser();
        self::assertNotSame(0, $uid);

        $connection = $this->getConnectionPool()->getConnectionForTable('fe_users');
        self::assertSame(1, $connection->count('*', 'fe_users', ['uid' => $uid]));
    }

    #[Test]
    public function frontEndUserHasNoUserNameByDefault(): void
    {
        $uid = $this->subject->createFrontEndUser();

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('fe_users');
        $result = $connection->select(['*'], 'fe_users', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame('', $row['username']);
    }

    #[Test]
    public function frontEndUserCanHaveUserName(): void
    {
        $uid = $this->subject->createFrontEndUser('', ['username' => 'Test name']);

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('fe_users');
        $result = $connection->select(['*'], 'fe_users', ['uid' => $uid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame('Test name', $row['username']);
    }

    #[Test]
    public function frontEndUserCanHaveSeveralUserGroups(): void
    {
        $feUserGroupUidOne = $this->subject->createFrontEndUserGroup();
        $feUserGroupUidTwo = $this->subject->createFrontEndUserGroup();
        $feUserGroupUidThree = $this->subject->createFrontEndUserGroup();
        $uid = $this->subject->createFrontEndUser(
            $feUserGroupUidOne . ', ' . $feUserGroupUidTwo . ', ' . $feUserGroupUidThree,
        );
        self::assertNotSame(0, $uid);

        $connection = $this->getConnectionPool()->getConnectionForTable('fe_users');
        self::assertSame(1, $connection->count('*', 'fe_users', ['uid' => $uid]));
    }

    #[Test]
    public function frontEndUserMustHaveNoZeroUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The column "uid" must not be set in $recordData.');

        $this->subject->createFrontEndUser('', ['uid' => 0]);
    }

    #[Test]
    public function frontEndUserMustHaveNoNonZeroUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The column "uid" must not be set in $recordData.');

        $this->subject->createFrontEndUser('', ['uid' => 99999]);
    }

    #[Test]
    public function frontEndUserMustHaveNoZeroUserGroupInTheDataArray(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The column "usergroup" must not be set in $recordData.');

        $this->subject->createFrontEndUser('', ['usergroup' => 0]);
    }

    #[Test]
    public function frontEndUserMustHaveNoNonZeroUserGroupInTheDataArray(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The column "usergroup" must not be set in $recordData.');

        $this->subject->createFrontEndUser('', ['usergroup' => 99999]);
    }

    #[Test]
    public function frontEndUserMustHaveNoUserGroupListInTheDataArray(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The column "usergroup" must not be set in $recordData.');

        $this->subject->createFrontEndUser(
            '',
            ['usergroup' => '1,2,4,5'],
        );
    }

    #[Test]
    public function createFrontEndUserWithEmptyGroupCreatesGroup(): void
    {
        $this->subject->createFrontEndUser('');

        $connection = $this->getConnectionPool()->getConnectionForTable('fe_groups');
        self::assertSame(1, $connection->count('*', 'fe_groups', []));
    }

    #[Test]
    public function frontEndUserMustHaveNoZeroUserGroupEvenIfSeveralGroupsAreProvided(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            '$frontEndUserGroups must contain a comma-separated list of UIDs. Each UID must be > 0.',
        );

        $feUserGroupUidOne = $this->subject->createFrontEndUserGroup();
        $feUserGroupUidTwo = $this->subject->createFrontEndUserGroup();
        $feUserGroupUidThree = $this->subject->createFrontEndUserGroup();

        $this->subject->createFrontEndUser(
            $feUserGroupUidOne . ', ' . $feUserGroupUidTwo . ', 0, ' . $feUserGroupUidThree,
        );
    }

    #[Test]
    public function frontEndUserMustHaveNoAlphabeticalCharactersInTheUserGroupList(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            '$frontEndUserGroups must contain a comma-separated list of UIDs. Each UID must be > 0.',
        );

        $feUserGroupUid = $this->subject->createFrontEndUserGroup();

        $this->subject->createFrontEndUser(
            $feUserGroupUid . ', abc',
        );
    }

    // Tests concerning fakeFrontend

    #[Test]
    public function createFakeFrontThrowsExceptionForNegativePageUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('$pageUid must be > 0.');

        /** @phpstan-ignore-next-line We are explicitly testing a contract violation here */
        $this->subject->createFakeFrontEnd(-1);
    }

    #[Test]
    public function createFakeFrontThrowsExceptionForZeroPageUid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('$pageUid must be > 0.');

        /** @phpstan-ignore-next-line We are explicitly testing a contract violation here */
        $this->subject->createFakeFrontEnd(0);
    }

    #[Test]
    public function createFakeFrontEndCreatesGlobalFrontEnd(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        self::assertInstanceOf(TypoScriptFrontendController::class, $GLOBALS['TSFE']);
    }

    #[Test]
    public function createFakeFrontEndDisablesFrontEndCaching(): void
    {
        if ((new Typo3Version())->getMajorVersion() >= 13) {
            self::markTestSkipped('TypoScriptFrontendController::no_cache got removed in TYPO3 13LTS.');
        }

        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $frontEndController = $GLOBALS['TSFE'];
        self::assertInstanceOf(TypoScriptFrontendController::class, $frontEndController);
        self::assertTrue($frontEndController->no_cache);
    }

    #[Test]
    public function createFakeFrontEndCreatesFrontEndUser(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        self::assertInstanceOf(
            FrontendUserAuthentication::class,
            $GLOBALS['TYPO3_REQUEST']->getAttribute('frontend.user'),
        );
    }

    #[Test]
    public function createFakeFrontEndCreatesContentObjectRenderer(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        self::assertInstanceOf(ContentObjectRenderer::class, $this->getFrontEndController()->cObj);
    }

    #[Test]
    public function createFakeFrontEndCreatesConfiguration(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        self::assertIsArray($this->getFrontEndController()->config);
    }

    #[Test]
    public function loginUserIsFalseAfterCreateFakeFrontEnd(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $isLoggedIn = (bool)$this->getContext()->getPropertyFromAspect('frontend.user', 'isLoggedIn');

        self::assertFalse($isLoggedIn);
    }

    #[Test]
    public function createFakeFrontEndUsesProvidedPageUidAsFrontEndId(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        self::assertSame($pageUid, (int)$GLOBALS['TYPO3_REQUEST']->getAttribute('frontend.page.information')->getId());
    }

    #[Test]
    public function createFakeFrontEndUsesSetsRootline(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $rootline = $GLOBALS['TYPO3_REQUEST']->getAttribute('frontend.page.information')->getRootLine();
        self::assertSame($pageUid, (int)$rootline[0]['uid']);
    }

    #[Test]
    public function getFakeFrontEndDomainReturnsDevDomain(): void
    {
        self::assertSame('typo3-test.dev', $this->subject->getFakeFrontEndDomain());
    }

    #[Test]
    public function getFakeSiteUrlReturnsSiteUrlOfDevDomain(): void
    {
        self::assertSame('http://typo3-test.dev/', $this->subject->getFakeSiteUrl());
    }

    /**
     * @return array<non-empty-string, array{0: non-empty-string, 1: string}>
     */
    public static function serverGlobalsDataProvider(): array
    {
        return [
            'DOCUMENT_ROOT' => ['DOCUMENT_ROOT', '/var/www/html/public'],
            'HTTP_HOST' => ['HTTP_HOST', 'typo3-test.dev'],
            'QUERY_STRING' => ['QUERY_STRING', ''],
            'REMOTE_ADDR' => ['REMOTE_ADDR', '127.0.0.1'],
            'REMOTE_HOST' => ['REMOTE_HOST', ''],
            'REQUEST_METHOD' => ['REQUEST_METHOD', 'GET'],
            'REQUEST_URI' => ['REQUEST_URI', '/1'],
            'SCRIPT_FILENAME' => ['SCRIPT_FILENAME', '/var/www/html/public/index.php'],
            'SCRIPT_NAME' => ['SCRIPT_NAME', '/index.php'],
        ];
    }

    /**
     * @param non-empty-string $key
     */
    #[Test]
    #[DataProvider('serverGlobalsDataProvider')]
    public function createFakeFrontEndPopulatesServerGlobals(string $key, string $expected): void
    {
        $this->subject->createFakeFrontEnd($this->subject->createFrontEndPage());

        self::assertSame($expected, $_SERVER[$key]);
    }

    /**
     * @return array<non-empty-string, array{0: non-empty-string, 1: string|bool}>
     */
    public static function indEnvDataProvider(): array
    {
        return [
            'HTTP_HOST' => ['HTTP_HOST', 'typo3-test.dev'],
            'TYPO3_HOST_ONLY' => ['TYPO3_HOST_ONLY', 'typo3-test.dev'],
            'TYPO3_PORT' => ['TYPO3_PORT', ''],
            'QUERY_STRING' => ['QUERY_STRING', ''],
            'HTTP_REFERER' => ['HTTP_REFERER', 'http://typo3-test.dev/'],
            'TYPO3_REQUEST_HOST' => ['TYPO3_REQUEST_HOST', 'http://typo3-test.dev'],
            'TYPO3_REQUEST_SCRIPT' => ['TYPO3_REQUEST_SCRIPT', 'http://typo3-test.dev/index.php'],
            'TYPO3_REQUEST_DIR' => ['TYPO3_REQUEST_DIR', 'http://typo3-test.dev/'],
            'TYPO3_SSL' => ['TYPO3_SSL', false],
            'TYPO3_REV_PROXY' => ['TYPO3_REV_PROXY', false],
            'SCRIPT_NAME' => ['SCRIPT_NAME', '/index.php'],
            'TYPO3_DOCUMENT_ROOT' => ['TYPO3_DOCUMENT_ROOT', '/var/www/html/public'],
            'SCRIPT_FILENAME' => ['SCRIPT_FILENAME', '/var/www/html/public/index.php'],
            'REMOTE_ADDR' => ['REMOTE_ADDR', '127.0.0.1'],
            'REMOTE_HOST' => ['REMOTE_HOST', ''],
            'HTTP_USER_AGENT' => [
                'HTTP_USER_AGENT',
                'Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0',
            ],
            'HTTP_ACCEPT_LANGUAGE' => ['HTTP_ACCEPT_LANGUAGE', 'de,en-US;q=0.7,en;q=0.3'],
            'HTTP_ACCEPT_ENCODING' => ['HTTP_ACCEPT_ENCODING', 'gzip, deflate, br'],
        ];
    }

    /**
     * @param non-empty-string $key
     */
    #[Test]
    #[DataProvider('indEnvDataProvider')]
    public function createFakeFrontEndPopulatesGlobalsAccessibleViaGetIndEnv(string $key, string|bool $expected): void
    {
        $this->subject->createFakeFrontEnd($this->subject->createFrontEndPage());

        self::assertSame($expected, GeneralUtility::getIndpEnv($key));
    }

    /**
     * @return array<non-empty-string, array{0: non-empty-string, 1: non-empty-string}>
     */
    public static function pageSpecificGlobalsWithPageUidDataProvider(): array
    {
        return [
            'REQUEST_URI' => ['REQUEST_URI', '/%1s'],
            'TYPO3_REQUEST_URL' => ['TYPO3_REQUEST_URL', 'http://typo3-test.dev/%1s'],
        ];
    }

    #[Test]
    #[DataProvider('pageSpecificGlobalsWithPageUidDataProvider')]
    public function createFakeFrontWithWithPageUsesGivenPageInUri(string $key, string $expectedWithPlaceholder): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $expected = \sprintf($expectedWithPlaceholder, $pageUid);
        self::assertSame($expected, GeneralUtility::getIndpEnv($key));
    }

    #[Test]
    public function fakeFrontEndAllowsCreatingTypoLinkToRootPage(): void
    {
        $rootPageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($rootPageUid);

        $typolinkUrl = $this->getFrontEndController()->cObj->typoLink_URL(['parameter' => $rootPageUid]);

        self::assertSame('/' . $rootPageUid, $typolinkUrl);
    }

    #[Test]
    public function fakeFrontEndAllowsCreatingTypoLinkToSubpageOfRootPage(): void
    {
        $rootPageUid = $this->subject->createFrontEndPage();
        $subpageUid = $this->subject->createFrontEndPage($rootPageUid);
        $this->subject->createFakeFrontEnd($rootPageUid);

        $typolinkUrl = $this->getFrontEndController()->cObj->typoLink_URL(['parameter' => $subpageUid]);

        self::assertSame('/' . $subpageUid, $typolinkUrl);
    }

    #[Test]
    public function fakeFrontEndAllowsLocationHeaderUrlWithLinkCreatedViaTypolink(): void
    {
        $rootPageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($rootPageUid);

        $typolinkUrl = $this->getFrontEndController()->cObj->typoLink_URL(['parameter' => $rootPageUid]);

        $expectedUrl = $this->subject->getFakeSiteUrl() . $rootPageUid;
        self::assertSame($expectedUrl, GeneralUtility::locationHeaderUrl($typolinkUrl));
    }

    #[Test]
    public function createFakeFrontEndSetsRequest(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        self::assertInstanceOf(ServerRequest::class, $GLOBALS['TYPO3_REQUEST'] ?? null);
    }

    #[Test]
    public function createFakeFrontEndReplacesExistingGlobalRequest(): void
    {
        $previousRequest = self::createStub(ServerRequestInterface::class);
        $GLOBALS['TYPO3_REQUEST'] = $previousRequest;

        $this->subject->createFakeFrontEnd($this->subject->createFrontEndPage());

        self::assertNotSame($previousRequest, $GLOBALS['TYPO3_REQUEST'] ?? null);
    }

    #[Test]
    public function createFakeFrontEndSetsRequestServerParameters(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);

        self::assertSame($_SERVER, $request->getServerParams());
    }

    #[Test]
    public function createFakeFrontEndSetsRequestApplicationTypeToFrontEnd(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertSame(SystemEnvironmentBuilder::REQUESTTYPE_FE, $request->getAttribute('applicationType'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestCurrentContentObject(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(ContentObjectRenderer::class, $request->getAttribute('currentContentObject'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestFrontendCacheCollector(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 13) {
            self::markTestSkipped('The request frontend cache collector is only available in TYPO3 v13 and above.');
        }

        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(CacheDataCollector::class, $request->getAttribute('frontend.cache.collector'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestFrontendCacheInstruction(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 13) {
            self::markTestSkipped('The request frontend cache instruction is only available in TYPO3 v13 and above.');
        }

        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(CacheInstruction::class, $request->getAttribute('frontend.cache.instruction'));
    }

    #[Test]
    public function createFakeFrontEndDisablesCachingInRequestFrontendCacheInstruction(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 13) {
            self::markTestSkipped('The request frontend cache instruction is only available in TYPO3 v13 and above.');
        }

        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        $cacheInstruction = $request->getAttribute('frontend.cache.instruction');
        self::assertInstanceOf(CacheInstruction::class, $cacheInstruction);
        self::assertFalse($cacheInstruction->isCachingAllowed());
    }

    #[Test]
    public function createFakeFrontEndSetsRequestFrontendController(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(TypoScriptFrontendController::class, $request->getAttribute('frontend.controller'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestFrontendPageInformation(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 13) {
            self::markTestSkipped('The request frontend page information is only available in TYPO3 v13 and above.');
        }

        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(PageInformation::class, $request->getAttribute('frontend.page.information'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestTypoScript(): void
    {
        $this->importCSVDataSet(self::FIXTURES_PATH . '/createFakeFrontEnd/Page.csv');

        $this->subject->createFakeFrontEnd(1);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(FrontendTypoScript::class, $request->getAttribute('frontend.typoscript'));
    }

    #[Test]
    public function createFakeFrontEndProvidesRequestTypoScriptWithTypoScriptSetupFromPage(): void
    {
        if ((new Typo3Version())->getMajorVersion() !== 12) {
            self::markTestSkipped('This feature is only available in TYPO3 v12.');
        }

        $this->importCSVDataSet(self::FIXTURES_PATH . '/createFakeFrontEnd/PageWithTemplate.csv');

        $this->subject->createFakeFrontEnd(1);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        $typoScript = $request->getAttribute('frontend.typoscript');
        self::assertInstanceOf(FrontendTypoScript::class, $typoScript);
        $setupArray = $typoScript->getSetupArray();
        self::assertArrayHasKey('plugin.', $setupArray);
        self::assertIsArray($setupArray['plugin.']);
        self::assertArrayHasKey('tx_oelib.', $setupArray['plugin.']);
        self::assertIsArray($setupArray['plugin.']['tx_oelib.']);
        self::assertArrayHasKey('foo', $setupArray['plugin.']['tx_oelib.']);
        self::assertSame('bar', $setupArray['plugin.']['tx_oelib.']['foo']);
    }

    #[Test]
    public function createFakeFrontEndUsesGlobalFrontendControllerForRequest(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $globalFrontendController = $GLOBALS['TSFE'] ?? null;
        self::assertInstanceOf(TypoScriptFrontendController::class, $globalFrontendController);
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertSame($globalFrontendController, $request->getAttribute('frontend.controller'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestFrontendUser(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(FrontendUserAuthentication::class, $request->getAttribute('frontend.user'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestLanguage(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(SiteLanguage::class, $request->getAttribute('language'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestLanguageToEnglish(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        $language = $request->getAttribute('language');
        self::assertInstanceOf(SiteLanguage::class, $language);
        self::assertSame('en-US', $language->getHreflang());
    }

    #[Test]
    public function createFakeFrontEndSetsRequestNormalizedParameters(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(NormalizedParams::class, $request->getAttribute('normalizedParams'));
    }

    #[Test]
    public function createFakeFrontEndPopulatesRequestNormalizedParameters(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        $normalizedParameters = $request->getAttribute('normalizedParams');
        self::assertInstanceOf(NormalizedParams::class, $normalizedParameters);
        self::assertSame('/' . $pageUid, $normalizedParameters->getRequestUri());
    }

    #[Test]
    public function createFakeFrontEndSetsRequestRouting(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(PageArguments::class, $request->getAttribute('routing'));
    }

    #[Test]
    public function createFakeFrontEndSetsRequestRoutingPageUid(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        $pageArguments = $request->getAttribute('routing');
        self::assertInstanceOf(PageArguments::class, $pageArguments);
        self::assertSame($pageUid, $pageArguments->getPageId());
    }

    #[Test]
    public function createFakeFrontEndSetsRequestSite(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        self::assertInstanceOf(ServerRequest::class, $request);
        self::assertInstanceOf(Site::class, $request->getAttribute('site'));
    }

    // Tests regarding user login and logout
    #[Test]
    public function createAndLoginFrontEndUserCreatesFrontEndUser(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);
        $this->subject->createAndLoginFrontEndUser();

        $connection = $this->getConnectionPool()->getConnectionForTable('fe_users');
        self::assertSame(1, $connection->count('*', 'fe_users', []));
    }

    #[Test]
    public function createAndLoginFrontEndUserWithRecordDataCreatesFrontEndUserWithThatData(): void
    {
        $name = 'John Doe';
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);

        $this->subject->createAndLoginFrontEndUser('', ['name' => $name]);

        $connection = $this->getConnectionPool()->getConnectionForTable('fe_users');
        self::assertSame(1, $connection->count('*', 'fe_users', ['name' => $name]));
    }

    #[Test]
    public function createAndLoginFrontEndUserLogsInFrontEndUser(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);
        $this->subject->createAndLoginFrontEndUser();

        $isLoggedIn = (bool)$this->getContext()->getPropertyFromAspect('frontend.user', 'isLoggedIn');
        self::assertTrue($isLoggedIn);
    }

    #[Test]
    public function createAndLoginFrontEndUserWithFrontEndUserGroupCreatesFrontEndUser(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);
        $frontEndUserGroupUid = $this->subject->createFrontEndUserGroup();
        $this->subject->createAndLoginFrontEndUser($frontEndUserGroupUid);

        $connection = $this->getConnectionPool()->getConnectionForTable('fe_users');
        self::assertSame(1, $connection->count('*', 'fe_users', []));
    }

    #[Test]
    public function createAndLoginFrontEndUserWithFrontEndUserGroupCreatesFrontEndUserWithGivenGroup(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);
        $frontEndUserGroupUid = $this->subject->createFrontEndUserGroup();
        $frontEndUserUid = $this->subject->createAndLoginFrontEndUser(
            $frontEndUserGroupUid,
        );

        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable('fe_users');
        $result = $connection->select(['*'], 'fe_users', ['uid' => $frontEndUserUid]);
        /** @var DatabaseRow|false $row */
        $row = $result->fetchAssociative();

        self::assertIsArray($row);
        self::assertSame($frontEndUserGroupUid, (int)$row['usergroup']);
    }

    #[Test]
    public function createAndLoginFrontEndUserWithFrontEndUserGroupDoesNotCreateFrontEndUserGroup(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);
        $frontEndUserGroupUid = $this->subject->createFrontEndUserGroup();

        $this->subject->createAndLoginFrontEndUser($frontEndUserGroupUid);

        $connection = $this->getConnectionPool()->getConnectionForTable('fe_groups');
        self::assertSame(1, $connection->count('*', 'fe_groups', []));
    }

    #[Test]
    public function createAndLoginFrontEndUserWithFrontEndUserGroupLogsInFrontEndUser(): void
    {
        $pageUid = $this->subject->createFrontEndPage();
        $this->subject->createFakeFrontEnd($pageUid);
        $frontEndUserGroupUid = $this->subject->createFrontEndUserGroup();
        $this->subject->createAndLoginFrontEndUser($frontEndUserGroupUid);

        $isLoggedIn = (bool)$this->getContext()->getPropertyFromAspect('frontend.user', 'isLoggedIn');
        self::assertTrue($isLoggedIn);
    }
}
