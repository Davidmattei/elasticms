<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Unit\Security;

use EMS\TableBundle\Exception\InvalidTableTokenException;
use EMS\TableBundle\Security\TableSigner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableSignerTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $signer = new TableSigner('secret');
        $token = $signer->sign('users', ['contentType' => 'page', 'ids' => [1, 2], 'draft' => true, 'label' => 'Café/ü']);

        self::assertMatchesRegularExpression('/^[\w\-]+\.[\w\-]+$/', $token);
        self::assertSame(['users', ['contentType' => 'page', 'ids' => [1, 2], 'draft' => true, 'label' => 'Café/ü']], $signer->verify($token));
        self::assertSame(['users', []], $signer->verify($signer->sign('users', [])));
    }

    public function testOtherSecretIsRejected(): void
    {
        $this->expectException(InvalidTableTokenException::class);
        new TableSigner('other')->verify(new TableSigner('secret')->sign('users', []));
    }

    public function testTamperedOptionsAreRejected(): void
    {
        $signer = new TableSigner('secret');
        [, $hash] = \explode('.', $signer->sign('users', ['contentType' => 'page']));
        [$data] = \explode('.', $signer->sign('users', ['contentType' => 'user']));

        $this->expectException(InvalidTableTokenException::class);
        $signer->verify($data.'.'.$hash);
    }

    #[DataProvider('invalidTokens')]
    public function testInvalidTokens(string $token): void
    {
        $this->expectException(InvalidTableTokenException::class);
        new TableSigner('secret')->verify($token);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'no signature' => ['eyJ9'];
        yield 'garbage' => ['a.b.c'];
    }
}
