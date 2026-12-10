<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\ServiceException;
use Scriptlog\Dao\LanguageDao;
use Scriptlog\Dao\TranslationDao;
use Scriptlog\Service\LanguageService;

/**
 * Unit tests for LanguageService.
 *
 * The service resolves its DAOs internally, so the test builds an instance
 * without invoking the constructor and injects mocked collaborators through
 * reflection. Every branch of the validation and delegation logic is covered.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Service\LanguageService
 */
class LanguageServiceTest extends TestCase
{
    /**
     * Mocked language DAO.
     *
     * @var LanguageDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $languageDao;

    /**
     * Mocked translation DAO.
     *
     * @var TranslationDao&\PHPUnit\Framework\MockObject\MockObject
     */
    private $translationDao;

    /**
     * Service under test.
     *
     * @var LanguageService
     */
    private $service;

    /**
     * Inject mocked DAOs into a constructor-less service instance.
     *
     * @return void
     */
    protected function setUp(): void
    {
        if (!defined('SCRIPTLOG')) {
            define('SCRIPTLOG', 'test');
        }

        $this->languageDao = $this->createMock(LanguageDao::class);
        $this->translationDao = $this->createMock(TranslationDao::class);

        $reflection = new ReflectionClass(LanguageService::class);
        $this->service = $reflection->newInstanceWithoutConstructor();

        foreach (array(
            'languageDao' => $this->languageDao,
            'translationDao' => $this->translationDao,
        ) as $property => $value) {
            $prop = $reflection->getProperty($property);
            $prop->setValue($this->service, $value);
        }
    }

    /**
     * Build a valid language payload.
     *
     * @param array $overrides Values to override
     * @return array
     */
    private function payload(array $overrides = array()): array
    {
        return array_merge(array(
            'lang_code' => 'en',
            'lang_name' => 'English',
            'lang_native' => 'English',
        ), $overrides);
    }

    /**
     * A language code is required.
     *
     * @return void
     */
    public function testCreateLanguageRequiresCode(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->createLanguage(array('lang_name' => 'English', 'lang_native' => 'English'));
    }

    /**
     * The language code must match the supported format.
     *
     * @return void
     */
    public function testCreateLanguageRejectsInvalidCodeFormat(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->createLanguage($this->payload(array('lang_code' => 'english')));
    }

    /**
     * A language name is required.
     *
     * @return void
     */
    public function testCreateLanguageRequiresName(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->createLanguage($this->payload(array('lang_name' => '')));
    }

    /**
     * A native language name is required.
     *
     * @return void
     */
    public function testCreateLanguageRequiresNativeName(): void
    {
        $this->expectException(ServiceException::class);

        $this->service->createLanguage($this->payload(array('lang_native' => '')));
    }

    /**
     * A duplicate language code is rejected.
     *
     * @return void
     */
    public function testCreateLanguageRejectsDuplicateCode(): void
    {
        $this->languageDao->method('codeExists')->with('en')->willReturn(true);

        $this->expectException(ServiceException::class);

        $this->service->createLanguage($this->payload());
    }

    /**
     * Creating a language lowercases the code and applies defaults.
     *
     * @return void
     */
    public function testCreateLanguageNormalizesCodeAndDefaults(): void
    {
        $this->languageDao->method('codeExists')->willReturn(false);
        $this->languageDao->expects($this->once())
            ->method('createLanguage')
            ->with($this->callback(function (array $data): bool {
                return $data['lang_code'] === 'id'
                    && $data['lang_direction'] === 'ltr'
                    && $data['lang_sort'] === 0
                    && $data['lang_is_default'] === 0
                    && $data['lang_is_active'] === 1
                    && array_key_exists('lang_locale', $data);
            }))
            ->willReturn(3);

        $this->assertSame(3, $this->service->createLanguage(
            $this->payload(array('lang_code' => 'ID', 'lang_name' => 'Indonesian', 'lang_native' => 'Bahasa Indonesia'))
        ));
    }

    /**
     * A new default language clears the previous default first.
     *
     * @return void
     */
    public function testCreateLanguageClearsPreviousDefault(): void
    {
        $this->languageDao->method('codeExists')->willReturn(false);
        $this->languageDao->expects($this->once())->method('setDefaultLanguage')->with(0);
        $this->languageDao->method('createLanguage')->willReturn(4);

        $this->service->createLanguage($this->payload(array('lang_is_default' => 1)));
    }

    /**
     * Updating a missing language is rejected.
     *
     * @return void
     */
    public function testUpdateLanguageRejectsUnknownId(): void
    {
        $this->languageDao->method('findById')->with(99)->willReturn(null);

        $this->expectException(ServiceException::class);

        $this->service->updateLanguage(99, array('lang_name' => 'X'));
    }

    /**
     * Changing to an existing code is rejected.
     *
     * @return void
     */
    public function testUpdateLanguageRejectsDuplicateCode(): void
    {
        $this->languageDao->method('findById')->willReturn(array(
            'ID' => 1, 'lang_code' => 'en', 'lang_is_default' => 0, 'lang_is_active' => 1,
        ));
        $this->languageDao->method('codeExists')->with('ar')->willReturn(true);

        $this->expectException(ServiceException::class);

        $this->service->updateLanguage(1, array('lang_code' => 'ar'));
    }

    /**
     * Setting the default flag updates the default language and removes the
     * flag from the column payload.
     *
     * @return void
     */
    public function testUpdateLanguageHandlesDefaultFlag(): void
    {
        $this->languageDao->method('findById')->willReturn(array(
            'ID' => 1, 'lang_code' => 'en', 'lang_is_default' => 1, 'lang_is_active' => 1,
        ));
        $this->languageDao->expects($this->once())->method('setDefaultLanguage')->with(2);
        $this->languageDao->expects($this->once())
            ->method('updateLanguage')
            ->with(2, array('lang_name' => 'Arabic'));

        $this->service->updateLanguage(2, array('lang_name' => 'Arabic', 'lang_is_default' => 1));
    }

    /**
     * Unknown and non-scalar columns are filtered before reaching the DAO.
     *
     * @return void
     */
    public function testUpdateLanguageFiltersUnsafeColumns(): void
    {
        $this->languageDao->method('findById')->willReturn(array(
            'ID' => 1, 'lang_code' => 'en', 'lang_is_default' => 0, 'lang_is_active' => 1,
        ));
        $this->languageDao->expects($this->once())
            ->method('updateLanguage')
            ->with(1, array('lang_name' => 'English', 'lang_sort' => 2));

        $this->service->updateLanguage(1, array(
            'lang_name' => 'English',
            'lang_sort' => 2,
            'evil_column' => 'x',
            'lang_locale' => array('nested'),
        ));
    }

    /**
     * Nothing is persisted when no safe column remains.
     *
     * @return void
     */
    public function testUpdateLanguageSkipsEmptyPayload(): void
    {
        $this->languageDao->method('findById')->willReturn(array(
            'ID' => 1, 'lang_code' => 'en', 'lang_is_default' => 0, 'lang_is_active' => 1,
        ));
        $this->languageDao->expects($this->never())->method('updateLanguage');

        $this->service->updateLanguage(1, array('unknown' => 'value'));
    }

    /**
     * Deleting a missing language is rejected.
     *
     * @return void
     */
    public function testDeleteLanguageRejectsUnknownId(): void
    {
        $this->languageDao->method('findById')->willReturn(null);

        $this->expectException(ServiceException::class);

        $this->service->deleteLanguage(5);
    }

    /**
     * The default language cannot be deleted.
     *
     * @return void
     */
    public function testDeleteLanguageRejectsDefaultLanguage(): void
    {
        $this->languageDao->method('findById')->willReturn(array('ID' => 1, 'lang_is_default' => 1));

        $this->expectException(ServiceException::class);

        $this->service->deleteLanguage(1);
    }

    /**
     * A non-default language is deleted.
     *
     * @return void
     */
    public function testDeleteLanguageDeletesNonDefault(): void
    {
        $this->languageDao->method('findById')->willReturn(array('ID' => 2, 'lang_is_default' => 0));
        $this->languageDao->expects($this->once())->method('deleteLanguage')->with(2);

        $this->service->deleteLanguage(2);
    }

    /**
     * Setting a missing language as default is rejected.
     *
     * @return void
     */
    public function testSetDefaultRejectsUnknownId(): void
    {
        $this->languageDao->method('findById')->willReturn(null);

        $this->expectException(ServiceException::class);

        $this->service->setDefaultLanguage(7);
    }

    /**
     * An inactive language cannot become default.
     *
     * @return void
     */
    public function testSetDefaultRejectsInactiveLanguage(): void
    {
        $this->languageDao->method('findById')->willReturn(array('ID' => 3, 'lang_is_active' => 0));

        $this->expectException(ServiceException::class);

        $this->service->setDefaultLanguage(3);
    }

    /**
     * An active language becomes the default.
     *
     * @return void
     */
    public function testSetDefaultUpdatesActiveLanguage(): void
    {
        $this->languageDao->method('findById')->willReturn(array('ID' => 3, 'lang_is_active' => 1));
        $this->languageDao->expects($this->once())->method('setDefaultLanguage')->with(3);

        $this->service->setDefaultLanguage(3);
    }

    /**
     * Active languages are delegated to the DAO.
     *
     * @return void
     */
    public function testGetActiveLanguagesDelegates(): void
    {
        $rows = array(array('ID' => 1, 'lang_code' => 'en'));
        $this->languageDao->method('findActiveLanguages')->willReturn($rows);

        $this->assertSame($rows, $this->service->getActiveLanguages());
    }

    /**
     * All languages are delegated to the DAO.
     *
     * @return void
     */
    public function testGetAllLanguagesDelegates(): void
    {
        $rows = array(array('ID' => 1), array('ID' => 2));
        $this->languageDao->method('findAllLanguages')->willReturn($rows);

        $this->assertSame($rows, $this->service->getAllLanguages());
    }

    /**
     * The default language lookup is delegated to the DAO.
     *
     * @return void
     */
    public function testGetDefaultLanguageDelegates(): void
    {
        $this->languageDao->method('findDefaultLanguage')->willReturn(array('ID' => 1));

        $this->assertSame(array('ID' => 1), $this->service->getDefaultLanguage());
    }

    /**
     * Lookup by code is delegated to the DAO.
     *
     * @return void
     */
    public function testGetLanguageByCodeDelegates(): void
    {
        $this->languageDao->method('findLanguageByCode')->with('ar')->willReturn(array('ID' => 2));

        $this->assertSame(array('ID' => 2), $this->service->getLanguageByCode('ar'));
    }

    /**
     * Lookup by ID is delegated to the DAO.
     *
     * @return void
     */
    public function testGetLanguageByIdDelegates(): void
    {
        $this->languageDao->method('findById')->with(2)->willReturn(array('ID' => 2));

        $this->assertSame(array('ID' => 2), $this->service->getLanguageById(2));
    }

    /**
     * Available codes are extracted from the active languages.
     *
     * @return void
     */
    public function testGetLanguageCodesExtractsActiveCodes(): void
    {
        $this->languageDao->method('findActiveLanguages')->willReturn(array(
            array('lang_code' => 'en'),
            array('lang_code' => 'ar'),
        ));

        $this->assertSame(array('en', 'ar'), $this->service->getLanguageCodes());
    }
}
