<?php

declare(strict_types=1);

namespace EMS\TableBundle\Security;

use EMS\TableBundle\Exception\InvalidTableTokenException;

/**
 * Signs the table type and options sent to the client, so the data endpoint can trust them without server-side state.
 */
final readonly class TableSigner
{
    private const string ALGORITHM = 'sha256';

    public function __construct(#[\SensitiveParameter] private string $secret)
    {
    }

    /** @param array<string, mixed> $options */
    public function sign(string $type, array $options): string
    {
        $data = self::encode(\json_encode([$type, $options], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));

        return $data.'.'.$this->hash($data);
    }

    /** @return array{string, array<string, mixed>} */
    public function verify(string $token): array
    {
        [$data, $hash] = \explode('.', $token, 2) + [1 => ''];
        if (!\hash_equals($this->hash($data), $hash)) {
            throw new InvalidTableTokenException('Invalid table token signature');
        }

        $decoded = \json_decode(self::decode($data), true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($decoded) || !\is_string($decoded[0] ?? null) || !\is_array($decoded[1] ?? null)) {
            throw new InvalidTableTokenException('Invalid table token payload');
        }

        /** @var array<string, mixed> $options */
        $options = $decoded[1];

        return [$decoded[0], $options];
    }

    private function hash(string $data): string
    {
        return self::encode(\hash_hmac(self::ALGORITHM, 'ems_table|'.$data, $this->secret, true));
    }

    private static function encode(string $value): string
    {
        return \rtrim(\strtr(\base64_encode($value), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        return \base64_decode(\strtr($value, '-_', '+/'), true) ?: throw new InvalidTableTokenException('Invalid table token encoding');
    }
}
