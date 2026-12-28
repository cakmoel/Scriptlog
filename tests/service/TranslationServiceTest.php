<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\ServiceException;
use Scriptlog\Core\TranslationLoader;
use Scriptlog\Dao\LanguageDao;
use Scriptlog\Dao\TranslationDao;
use Scriptlog\Service\TranslationService;

/**
 * Unit tests for TranslationService.
 *
 * The service builds its own DAOs and loader, so the test instantiates it
 * without the constructor and injects mocks via reflection. Covers input
 * validation, pagination math, import/export flows, and cache invalidation.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Service\TranslationService
 */
class TranslationServiceTest extends TestCase
{
    /**
     * Mocked translation DAO.
     *
     * @var TranslationDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $translationDao;

    /**
     * Mocked language DAO.
     *
     * @var LanguageDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $languageDao;

    /**
     * Mocked translation loader.
     *
     * @var TranslationLoader&\PHPUnit\Framework\MockObject\MockObject
     */
    private $loader;

    /**
     * Service under test.
     *
     * @var TranslationService
     */
    private $service;

    /**
     * Inject mocked collaborators into a constructor-less instance.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->translationDao = $this->createMock(TranslationDao::class);
        $this->languageDao = $this->createMock(LanguageDao::class);
        $this->loader = $this->createMock(TranslationLoader::class);

        $reflection = new ReflectionClass(TranslationService::class);
        $this->service = $reflection->newInstanceWithoutConstructor();

        foreach (array(
            'translationDao' => $this->translationDao,
            'languageDao' => $this->languageDao,
            'loader' => $this->loader,
        ) as $property => $value) {
            $reflection->getProperty($property)->setValue($this->service, $value);
        }
    }

    /**
     * Build a valid translation payload.
     *
     * @param array $overrides Values to override
     * @return array
     */
    private function payload(array $overrides = array()): array
    {
        return array_merge(array(
            'lang_code' => 'en',
            'translation_key' => 'nav.home',
            'translation_value' => 'Home',
        ), $overrides);
    }

    /**
     * A language code is required.
     *
     * @return void
     */
    public function testCreateTranslationRequiresLanguageCode(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->createTranslation($this->payload(array('lang_code' => '')));
    }

    /**
     * A translation key is required.
     *
     * @return void
     */
    public function testCreateTranslationRequiresKey(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->createTranslation($this->payload(array('translation_key' => '')));
    }

    /**
     * The key must use the allowed character set.
     *
     * @return void
     */
    public function testCreateTranslationRejectsInvalidKeyFormat(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->createTranslation($this->payload(array('translation_key' => 'bad key!')));
    }

    /**
     * A value is required.
     *
     * @return void
     */
    public function testCreateTranslationRequiresValue(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->createTranslation($this->payload(array('translation_value' => '   ')));
    }

    /**
     * The language must exist.
     *
     * @return void
     */
    public function testCreateTranslationRejectsUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->with('xx')->willReturn(null);

        $this->expectException(ServiceException::class);

        $this->service->createTranslation($this->payload(array('lang_code' => 'xx')));
    }

    /**
     * Duplicate keys for the same language are rejected.
     *
     * @return void
     */
    public function testCreateTranslationRejectsDuplicateKey(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 1));
        $this->translationDao->method('findTranslationByKey')->with(1, 'nav.home')->willReturn(array('ID' => 5));

        $this->expectException(ServiceException::class);

        $this->service->createTranslation($this->payload());
    }

    /**
     * A valid translation is persisted with defaults and the cache invalidated.
     *
     * @return void
     */
    public function testCreateTranslationPersistsAndInvalidatesCache(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 1));
        $this->translationDao->method('findTranslationByKey')->willReturn(null);
        $this->translationDao->expects($this->once())
            ->method('createTranslation')
            ->with($this->callback(function (array $data): bool {
                return $data['lang_id'] === 1
                    && $data['translation_key'] === 'nav.home'
                    && $data['translation_value'] === 'Home'
                    && $data['translation_context'] === null
                    && $data['is_html'] === false;
            }))
            ->willReturn(17);
        $this->loader->expects($this->once())->method('invalidate')->with('en');

        $this->assertSame(17, $this->service->createTranslation($this->payload()));
    }

    /**
     * Updating a missing translation is rejected.
     *
     * @return void
     */
    public function testUpdateTranslationRejectsUnknownId(): void
    {
        $this->translationDao->method('findById')->with(99)->willReturn(null);

        $this->expectException(ServiceException::class);

        $this->service->updateTranslation(99, array('translation_value' => 'x'));
    }

    /**
     * Existing values are kept for omitted fields and the cache is invalidated.
     *
     * @return void
     */
    public function testUpdateTranslationKeepsExistingValues(): void
    {
        $this->translationDao->method('findById')->willReturn(array(
            'ID' => 4,
            'lang_id' => 2,
            'translation_value' => 'Old',
            'translation_context' => 'nav',
            'is_html' => 1,
        ));
        $this->languageDao->method('findById')->with(2)->willReturn(array('lang_code' => 'ar'));
        $this->translationDao->expects($this->once())
            ->method('updateTranslation')
            ->with(4, array(
                'translation_value' => 'Old',
                'translation_context' => 'nav',
                'is_html' => 1,
            ));
        $this->loader->expects($this->once())->method('invalidate')->with('ar');

        $this->service->updateTranslation(4, array());
    }

    /**
     * Provided values override the stored ones.
     *
     * @return void
     */
    public function testUpdateTranslationUsesProvidedValues(): void
    {
        $this->translationDao->method('findById')->willReturn(array(
            'ID' => 4,
            'lang_id' => 2,
            'translation_value' => 'Old',
            'translation_context' => 'nav',
            'is_html' => 0,
        ));
        $this->languageDao->method('findById')->willReturn(array('lang_code' => 'ar'));
        $this->translationDao->expects($this->once())
            ->method('updateTranslation')
            ->with(4, array(
                'translation_value' => 'New',
                'translation_context' => 'form',
                'is_html' => 1,
            ));
        $this->loader->expects($this->once())->method('invalidate')->with('ar');

        $this->service->updateTranslation(4, array(
            'translation_value' => 'New',
            'translation_context' => 'form',
            'is_html' => 1,
        ));
    }

    /**
     * Deleting a missing translation is rejected.
     *
     * @return void
     */
    public function testDeleteTranslationRejectsUnknownId(): void
    {
        $this->translationDao->method('findById')->willReturn(null);

        $this->expectException(ServiceException::class);

        $this->service->deleteTranslation(99);
    }

    /**
     * Deleting a translation removes it and invalidates the cache.
     *
     * @return void
     */
    public function testDeleteTranslationRemovesAndInvalidates(): void
    {
        $this->translationDao->method('findById')->willReturn(array('ID' => 4, 'lang_id' => 2));
        $this->languageDao->method('findById')->willReturn(array('lang_code' => 'ar'));
        $this->translationDao->expects($this->once())->method('deleteTranslation')->with(4);
        $this->loader->expects($this->once())->method('invalidate')->with('ar');

        $this->service->deleteTranslation(4);
    }

    /**
     * An unknown language yields an empty translation list.
     *
     * @return void
     */
    public function testGetTranslationsReturnsEmptyForUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->assertSame(array(), $this->service->getTranslations('xx'));
    }

    /**
     * Pagination is converted to a zero-based offset.
     *
     * @return void
     */
    public function testGetTranslationsComputesOffset(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 1));
        $this->translationDao->expects($this->once())
            ->method('findTranslationsPaginated')
            ->with(1, 20, 10)
            ->willReturn(array(array('ID' => 1)));

        $this->assertSame(
            array(array('ID' => 1)),
            $this->service->getTranslations('en', 3, 10)
        );
    }

    /**
     * Context filtering returns empty for an unknown language.
     *
     * @return void
     */
    public function testGetTranslationsByContextReturnsEmptyForUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->assertSame(array(), $this->service->getTranslationsByContext('xx', 'nav'));
    }

    /**
     * Context filtering computes the offset and forwards the context.
     *
     * @return void
     */
    public function testGetTranslationsByContextComputesOffset(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 1));
        $this->translationDao->expects($this->once())
            ->method('findByContextPaginated')
            ->with(1, 'nav', 5, 5)
            ->willReturn(array());

        $this->assertSame(array(), $this->service->getTranslationsByContext('en', 'nav', 2, 5));
    }

    /**
     * Search returns empty for an unknown language.
     *
     * @return void
     */
    public function testSearchTranslationsReturnsEmptyForUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->assertSame(array(), $this->service->searchTranslations('xx', 'home'));
    }

    /**
     * Search computes the offset and forwards the query.
     *
     * @return void
     */
    public function testSearchTranslationsComputesOffset(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 1));
        $this->translationDao->expects($this->once())
            ->method('searchPaginated')
            ->with(1, 'home', 10, 10)
            ->willReturn(array(array('ID' => 2)));

        $this->assertSame(
            array(array('ID' => 2)),
            $this->service->searchTranslations('en', 'home', 2, 10)
        );
    }

    /**
     * Counting for an unknown language returns zero.
     *
     * @return void
     */
    public function testCountAllReturnsZeroForUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->assertSame(0, $this->service->countAll('xx'));
    }

    /**
     * Counting delegates to the DAO for a known language.
     *
     * @return void
     */
    public function testCountAllDelegatesForKnownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 3));
        $this->translationDao->method('countByLanguage')->with(3)->willReturn(12);

        $this->assertSame(12, $this->service->countAll('en'));
    }

    /**
     * The global count delegates to the DAO.
     *
     * @return void
     */
    public function testCountAllTranslationsDelegates(): void
    {
        $this->translationDao->method('countAllTranslations')->willReturn(120);

        $this->assertSame(120, $this->service->countAllTranslations());
    }

    /**
     * Listing all translations paginates from a zero-based offset.
     *
     * @return void
     */
    public function testGetAllTranslationsComputesOffset(): void
    {
        $this->translationDao->expects($this->once())
            ->method('findAllTranslationsPaginated')
            ->with(40, 20)
            ->willReturn(array());

        $this->assertSame(array(), $this->service->getAllTranslations(3, 20));
    }

    /**
     * Context counts return zero for an unknown language.
     *
     * @return void
     */
    public function testCountByContextReturnsZeroForUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->assertSame(0, $this->service->countByContext('xx', 'nav'));
    }

    /**
     * Context counts delegate to the DAO.
     *
     * @return void
     */
    public function testCountByContextDelegates(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 1));
        $this->translationDao->method('countByContext')->with(1, 'nav')->willReturn(6);

        $this->assertSame(6, $this->service->countByContext('en', 'nav'));
    }

    /**
     * Search counts return zero for an unknown language.
     *
     * @return void
     */
    public function testCountSearchReturnsZeroForUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->assertSame(0, $this->service->countSearch('xx', 'home'));
    }

    /**
     * Search counts delegate to the DAO.
     *
     * @return void
     */
    public function testCountSearchDelegates(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 1));
        $this->translationDao->method('countSearch')->with(1, 'home')->willReturn(2);

        $this->assertSame(2, $this->service->countSearch('en', 'home'));
    }

    /**
     * Importing for an unknown language is rejected.
     *
     * @return void
     */
    public function testImportFromArrayRejectsUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->expectException(ServiceException::class);

        $this->service->importFromArray('xx', array('a' => 'b'));
    }

    /**
     * Importing updates existing keys, creates new ones, and invalidates cache.
     *
     * @return void
     */
    public function testImportFromArrayUpdatesCreatesAndInvalidates(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 2));

        $this->translationDao->method('findTranslationByKey')
            ->willReturnCallback(function (int $langId, string $key) {
                return $key === 'existing.key' ? array('ID' => 8) : null;
            });

        $this->translationDao->expects($this->once())
            ->method('updateTranslation')
            ->with(8, array('translation_value' => 'Updated'));

        $this->translationDao->expects($this->once())
            ->method('createTranslation')
            ->with(array(
                'lang_id' => 2,
                'translation_key' => 'new.key',
                'translation_value' => 'Created',
            ))
            ->willReturn(9);

        $this->loader->expects($this->once())->method('invalidate')->with('ar');

        $this->assertSame(2, $this->service->importFromArray('ar', array(
            'existing.key' => 'Updated',
            'new.key' => 'Created',
        )));
    }

    /**
     * Importing a malformed translation map is rejected.
     *
     * @return void
     */
    public function testImportFromArrayRejectsNonStringValue(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->importFromArray('ar', array('good.key' => array('nested')));
    }

    /**
     * Importing an invalid key is rejected.
     *
     * @return void
     */
    public function testImportFromArrayRejectsInvalidKey(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->importFromArray('ar', array('bad key!' => 'value'));
    }

    /**
     * Exporting an unknown language is rejected.
     *
     * @return void
     */
    public function testExportToArrayRejectsUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->expectException(ServiceException::class);

        $this->service->exportToArray('xx');
    }

    /**
     * Exporting returns the DAO payload for a known language.
     *
     * @return void
     */
    public function testExportToArrayDelegates(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 2));
        $this->translationDao->method('exportToJson')->with(2)->willReturn(array('a' => 'b'));

        $this->assertSame(array('a' => 'b'), $this->service->exportToArray('ar'));
    }

    /**
     * Context listing delegates to the DAO.
     *
     * @return void
     */
    public function testGetContextsDelegates(): void
    {
        $this->translationDao->method('getDistinctContexts')->willReturn(array('nav', 'form'));

        $this->assertSame(array('nav', 'form'), $this->service->getContexts());
    }

    /**
     * Cache regeneration invalidates then reloads the locale.
     *
     * @return void
     */
    public function testRegenerateCacheInvalidatesAndLoads(): void
    {
        $this->loader->expects($this->once())->method('invalidate')->with('en');
        $this->loader->expects($this->once())->method('load')->with('en')->willReturn(array());

        $this->service->regenerateCache('en');
    }

    /**
     * The translation count is zero for an unknown language.
     *
     * @return void
     */
    public function testGetTranslationCountReturnsZeroForUnknownLanguage(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(null);

        $this->assertSame(0, $this->service->getTranslationCount('xx'));
    }

    /**
     * The translation count delegates to the DAO for a known language.
     *
     * @return void
     */
    public function testGetTranslationCountDelegates(): void
    {
        $this->languageDao->method('findLanguageByCode')->willReturn(array('ID' => 5));
        $this->translationDao->method('countByLanguage')->with(5)->willReturn(11);

        $this->assertSame(11, $this->service->getTranslationCount('en'));
    }
}
