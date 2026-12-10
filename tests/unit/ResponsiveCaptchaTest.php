<?php

use PHPUnit\Framework\TestCase;
use Scriptlog\Core\ResponsiveCaptcha;

/**
 * Unit tests for ResponsiveCaptcha.
 *
 * The constructor starts a PHP session, so tests instantiate the class
 * without it and drive the answer checking and question generators directly
 * through reflection.
 *
 * @category Tests
 * @coversDefaultClass Scriptlog\Core\ResponsiveCaptcha
 */
class ResponsiveCaptchaTest extends TestCase
{
    /**
     * Session snapshot restored after each test.
     *
     * @var array
     */
    private $sessionSnapshot;

    /**
     * Captcha instance built without starting a session.
     *
     * @var ResponsiveCaptcha
     */
    private $captcha;

    /**
     * Reflection handle.
     *
     * @var ReflectionClass
     */
    private $reflection;

    /**
     * Prepare the session snapshot and the constructor-less instance.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->sessionSnapshot = isset($_SESSION) ? $_SESSION : array();
        $_SESSION = array();

        $this->reflection = new ReflectionClass(ResponsiveCaptcha::class);
        $this->captcha = $this->reflection->newInstanceWithoutConstructor();
    }

    /**
     * Restore the session snapshot.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_SESSION = $this->sessionSnapshot;
    }

    /**
     * Invoke a non-public method.
     *
     * @param string $method Method name
     * @param array $args Arguments
     * @return mixed
     */
    private function invoke(string $method, array $args = array())
    {
        $ref = $this->reflection->getMethod($method);
        if (PHP_VERSION_ID < 80100) {
            $ref->setAccessible(true);
        }

        return $ref->invokeArgs($this->captcha, $args);
    }

    /**
     * Checking without a stored answer raises an exception.
     *
     * @return void
     */
    public function testCheckAnswerRequiresStoredAnswer(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('The captcha answer session variable is not set');

        $this->captcha->checkAnswer('anything');
    }

    /**
     * A numeric answer matching the stored value succeeds and is consumed.
     *
     * @return void
     */
    public function testCheckAnswerAcceptsNumericAnswer(): void
    {
        $_SESSION['ResponsiveCaptchaAnswer'] = 7;

        $this->assertTrue($this->captcha->checkAnswer(' 7 '));
        $this->assertArrayNotHasKey('ResponsiveCaptchaAnswer', $_SESSION);
    }

    /**
     * The spelled-out number is also accepted.
     *
     * @return void
     */
    public function testCheckAnswerAcceptsWordAnswer(): void
    {
        $_SESSION['ResponsiveCaptchaAnswer'] = 21;

        $this->assertTrue($this->captcha->checkAnswer('Twenty-One'));
    }

    /**
     * A wrong answer throws and clears the stored value.
     *
     * @return void
     */
    public function testCheckAnswerRejectsWrongAnswer(): void
    {
        $_SESSION['ResponsiveCaptchaAnswer'] = 7;

        try {
            $this->captcha->checkAnswer('8');
            $this->fail('Expected an exception for a wrong answer');
        } catch (Exception $e) {
            $this->assertSame('Incorrect captcha response', $e->getMessage());
        }

        $this->assertArrayNotHasKey('ResponsiveCaptchaAnswer', $_SESSION);
    }

    /**
     * Numbers are rendered as English words.
     *
     * @return void
     */
    public function testGetWordFromNumber(): void
    {
        $this->assertSame('zero', $this->invoke('getWordFromNumber', array(0)));
        $this->assertSame('twenty', $this->invoke('getWordFromNumber', array(20)));
        $this->assertSame('one hundred', $this->invoke('getWordFromNumber', array(100)));
        $this->assertSame('twenty-one', $this->invoke('getWordFromNumber', array(21)));
        $this->assertSame('thirty-five', $this->invoke('getWordFromNumber', array(35)));
        $this->assertSame('ninety', $this->invoke('getWordFromNumber', array(90)));
        $this->assertSame('ninety-nine', $this->invoke('getWordFromNumber', array(99)));
        $this->assertFalse($this->invoke('getWordFromNumber', array('5')));
    }

    /**
     * Numbers above one hundred are rejected.
     *
     * @return void
     */
    public function testGetWordFromNumberRejectsOutOfRange(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Number is out of range!');

        $this->invoke('getWordFromNumber', array(101));
    }

    /**
     * Storing an answer writes it to the session.
     *
     * @return void
     */
    public function testStoreAnswerWritesSession(): void
    {
        $this->invoke('storeAnswer', array('abc'));

        $this->assertSame('abc', $_SESSION['ResponsiveCaptchaAnswer']);
    }

    /**
     * Unique integers are within range and distinct.
     *
     * @return void
     */
    public function testGetUniqueIntegers(): void
    {
        $numbers = $this->invoke('getUniqueIntegers', array(3));

        $this->assertCount(3, $numbers);
        $this->assertCount(3, array_unique($numbers));
        foreach ($numbers as $number) {
            $this->assertGreaterThanOrEqual(0, $number);
            $this->assertLessThanOrEqual(100, $number);
        }
    }

    /**
     * Requesting the whole range is rejected.
     *
     * @return void
     */
    public function testGetUniqueIntegersRejectsOutOfRange(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Requested numbers are out of range!');

        $this->invoke('getUniqueIntegers', array(100));
    }

    /**
     * All arithmetic generators produce a question and store a numeric answer.
     *
     * @return void
     */
    public function testArithmeticGenerators(): void
    {
        $generators = array(
            'getAdditionProblem' => array(0, 20),
            'getSubtractionProblem' => array(0, 10),
            'getMultiplicationProblem' => array(0, 100),
            'getDivisionProblem' => array(1, 10),
        );

        foreach ($generators as $method => $bounds) {
            for ($i = 0; $i < 5; $i++) {
                $question = $this->invoke($method);

                $this->assertIsString($question);
                $this->assertStringStartsWith('What is ', $question);
                $this->assertArrayHasKey('ResponsiveCaptchaAnswer', $_SESSION);
                $this->assertIsInt($_SESSION['ResponsiveCaptchaAnswer']);
                $this->assertGreaterThanOrEqual($bounds[0], $_SESSION['ResponsiveCaptchaAnswer'], $method);
                $this->assertLessThanOrEqual($bounds[1], $_SESSION['ResponsiveCaptchaAnswer'], $method);
            }
        }
    }

    /**
     * The letter problem asks for a position inside a known word.
     *
     * @return void
     */
    public function testLetterProblem(): void
    {
        $question = $this->invoke('getLetterProblem');

        $this->assertMatchesRegularExpression(
            '/^What is the (first|second|third|fourth|fifth|last) letter in [a-z]+\?$/',
            $question
        );

        preg_match('/ in ([a-z]+)\?$/', $question, $matches);
        $answer = $_SESSION['ResponsiveCaptchaAnswer'];
        $this->assertIsString($answer);
        $this->assertStringContainsString($answer, $matches[1]);
    }

    /**
     * The number problem asks for the smallest or largest of three numbers.
     *
     * @return void
     */
    public function testNumberProblem(): void
    {
        $question = $this->invoke('getNumberProblem');

        $this->assertMatchesRegularExpression('/^Which is (smallest|largest): .+\?$/', $question);
        $this->assertIsInt($_SESSION['ResponsiveCaptchaAnswer']);
        $this->assertGreaterThanOrEqual(0, $_SESSION['ResponsiveCaptchaAnswer']);
        $this->assertLessThanOrEqual(100, $_SESSION['ResponsiveCaptchaAnswer']);
    }

    /**
     * The public dispatcher always returns a question and stores an answer.
     *
     * @return void
     */
    public function testGetNewQuestionDispatches(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $question = $this->captcha->getNewQuestion();

            $this->assertIsString($question);
            $this->assertNotSame('', $question);
            $this->assertArrayHasKey('ResponsiveCaptchaAnswer', $_SESSION);
        }
    }
}
