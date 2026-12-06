<?php

declare(strict_types=1);

namespace WebwareTest\Acl\Validator;

use Laminas\ServiceManager\ServiceManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\Acl\Assertion\OwnershipAssertion;
use Webware\Acl\AssertionManager;
use Webware\Acl\Validator\Assertion;

use function array_values;

#[CoversClass(Assertion::class)]
final class AssertionTest extends TestCase
{
    #[Test]
    public function anArrayWithANonStringReportsTheInvalidType(): void
    {
        $validator = $this->validator();

        self::assertFalse($validator->isValid([123]));
        self::assertContains(
            'Expected a string|string[], received: array',
            array_values($validator->getMessages()),
        );
    }

    #[Test]
    public function aNullValueReportsThatNullableIsRequired(): void
    {
        $validator = $this->validator();

        self::assertFalse($validator->isValid(null));
        self::assertContains(
            'To accept null, the "nullable" option must be set to true',
            array_values($validator->getMessages()),
        );
    }

    #[Test]
    public function anUnknownArrayItemIsNamedInTheMessage(): void
    {
        $validator = $this->validator();

        self::assertFalse($validator->isValid(['Ownership', 'Nope']));
        self::assertContains(
            'Assertion Nope cannot be located by the AssertionManager',
            array_values($validator->getMessages()),
        );
    }

    #[Test]
    public function arrayOfKnownAssertionsIsValid(): void
    {
        self::assertTrue($this->validator()->isValid(['Ownership']));
    }

    #[Test]
    public function arrayWithUnknownAssertionIsInvalid(): void
    {
        self::assertFalse($this->validator()->isValid(['Ownership', 'Nope']));
    }

    #[Test]
    public function aWhitespaceArrayItemReportsTheInvalidType(): void
    {
        // The whitespace item is not a name to look up, so the type message is the one
        // that has to be reported rather than "not found".
        $validator = $this->validator();

        self::assertFalse($validator->isValid([' ']));
        self::assertContains(
            'Expected a string|string[], received: array',
            array_values($validator->getMessages()),
        );
    }

    #[Test]
    public function emptyArrayElementIsInvalid(): void
    {
        self::assertFalse($this->validator()->isValid(['']));
    }

    #[Test]
    public function emptyStringIsTreatedAsNull(): void
    {
        self::assertTrue($this->validator(['nullable' => true])->isValid(''));
    }

    #[Test]
    public function knownAssertionIsValid(): void
    {
        self::assertTrue($this->validator()->isValid('Ownership'));
    }

    #[Test]
    public function nonNullableNullIsInvalid(): void
    {
        self::assertFalse($this->validator()->isValid(null));
    }

    #[Test]
    public function nonStringNonArrayValueIsRejected(): void
    {
        self::assertFalse($this->validator()->isValid(123));
    }

    #[Test]
    public function nullableNullIsValid(): void
    {
        self::assertTrue($this->validator(['nullable' => true])->isValid(null));
    }

    #[Test]
    public function nullOptionsDefaultToNonNullable(): void
    {
        self::assertFalse(new Assertion($this->assertionManager(), null)->isValid(null));
    }

    #[Test]
    public function theDefaultOptionsAreNotNullable(): void
    {
        self::assertFalse(new Assertion($this->assertionManager())->isValid(null));
    }

    #[Test]
    public function unknownAssertionIsInvalid(): void
    {
        self::assertFalse($this->validator()->isValid('Nope'));
    }

    #[Test]
    public function whitespaceOnlyStringIsTreatedAsNull(): void
    {
        // With a trim, the value collapses to null and the nullable option accepts it.
        // Without one it would be looked up as an assertion name and rejected.
        self::assertTrue($this->validator(['nullable' => true])->isValid('   '));
    }

    private function assertionManager(): AssertionManager
    {
        $manager = new AssertionManager(new ServiceManager());
        $manager->configure([
            'aliases'   => ['Ownership' => OwnershipAssertion::class],
            'factories' => [OwnershipAssertion::class => OwnershipAssertion::class],
        ]);

        return $manager;
    }

    /**
     * @param array{nullable?: bool} $options
     */
    private function validator(array $options = ['nullable' => false]): Assertion
    {
        return new Assertion($this->assertionManager(), $options);
    }
}
