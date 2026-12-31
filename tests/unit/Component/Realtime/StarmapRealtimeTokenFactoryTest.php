<?php

declare(strict_types=1);

namespace Stu\Component\Realtime;

use InvalidArgumentException;
use Noodlehaus\Config;
use Stu\StuTestCase;

final class StarmapRealtimeTokenFactoryTest extends StuTestCase
{
    private string|false $previousSecret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousSecret = getenv('STU_REALTIME_SECRET');
        putenv('STU_REALTIME_SECRET');
    }

    protected function tearDown(): void
    {
        putenv($this->previousSecret === false ? 'STU_REALTIME_SECRET' : 'STU_REALTIME_SECRET=' . $this->previousSecret);
        parent::tearDown();
    }

    public function testMissingOrInvalidSecretCannotIssueTokens(): void
    {
        foreach ([null, '', 'the key to encrypt map data', 'stu', 123, str_repeat('a', 31), str_repeat(' ', 64)] as $secret) {
            $config = new Config([]);
            $config->set('game.map.encryptionKey', $secret);
            try {
                new StarmapRealtimeTokenFactory($config)->create(101, 2);
                self::fail('Invalid signing secret was accepted');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('STU_REALTIME_SECRET', $error->getMessage());
            }
        }
    }

    public function testDedicatedSecretSignsTheIssuedClaims(): void
    {
        $secret = str_repeat('1234567890abcdef', 4);
        $config = new Config([]);
        $config->set('game.map.encryptionKey', $secret);
        $token = new StarmapRealtimeTokenFactory($config)->create(101, 2);
        [$payload, $signature] = explode('.', $token);
        self::assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $secret, true)), '+/', '-_'), '='), $signature);
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(101, $claims['userId']);
        self::assertSame(2, $claims['layerId']);
        self::assertGreaterThan(time(), $claims['exp']);
    }

    public function testScanSnapshotIsEncryptedAndAuthenticated(): void
    {
        $secret = str_repeat('1234567890abcdef', 4);
        $config = new Config([]);
        $config->set('game.map.encryptionKey', $secret);
        $factory = new StarmapRealtimeTokenFactory($config);
        $scan = '{"spacecrafts":[{"id":123456789,"name":"Testschiff"}]}';
        $first = base64_decode($factory->encryptScan($scan), true);
        $second = base64_decode($factory->encryptScan($scan), true);
        self::assertIsString($first);
        self::assertIsString($second);
        self::assertNotSame($first, $second);
        self::assertStringNotContainsString('123456789', $first);
        self::assertSame($scan, openssl_decrypt(substr($first, 28), 'aes-256-gcm', hash('sha256', $secret, true), OPENSSL_RAW_DATA, substr($first, 0, 12), substr($first, 12, 16)));
        $first[28] = chr(ord($first[28]) ^ 1);
        self::assertFalse(openssl_decrypt(substr($first, 28), 'aes-256-gcm', hash('sha256', $secret, true), OPENSSL_RAW_DATA, substr($first, 0, 12), substr($first, 12, 16)));
    }

    public function testInstanceSecretIsUsedForTokensAndScansEvenWithSharedMapImages(): void
    {
        $config = new Config([]);
        $config->set('game.map.encryptionKey', str_repeat('m', 64));
        $secret = str_repeat('r', 64);
        $config->set('realtime.secret', $secret);
        $factory = new StarmapRealtimeTokenFactory($config);
        [$payload, $signature] = explode('.', $factory->create(101, 2));
        self::assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $secret, true)), '+/', '-_'), '='), $signature);
        $scan = base64_decode($factory->encryptScan('scan'), true);
        self::assertIsString($scan);
        self::assertSame('scan', openssl_decrypt(substr($scan, 28), 'aes-256-gcm', hash('sha256', $secret, true), OPENSSL_RAW_DATA, substr($scan, 0, 12), substr($scan, 12, 16)));
    }

    public function testInvalidInstanceSecretCannotFallBackToMapKey(): void
    {
        foreach ([null, '', false, 1, str_repeat('x', 31), str_repeat(' ', 64)] as $secret) {
            $config = new Config([]);
            $config->set('game.map.encryptionKey', str_repeat('m', 64));
            $config->set('realtime.secret', $secret);
            try {
                new StarmapRealtimeTokenFactory($config)->create(101, 2);
                self::fail('Invalid instance secret was accepted');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('realtime.secret', $error->getMessage());
            }
        }
    }

    public function testEnvironmentSecretHasPrecedence(): void
    {
        $secret = str_repeat('fedcba0987654321', 4);
        putenv('STU_REALTIME_SECRET=' . $secret);
        $config = new Config([]);
        $config->set('game.map.encryptionKey', str_repeat('a', 64));
        $config->set('realtime.secret', str_repeat('b', 64));
        $token = new StarmapRealtimeTokenFactory($config)->create(101, 2);
        [$payload, $signature] = explode('.', $token);
        self::assertSame(rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $secret, true)), '+/', '-_'), '='), $signature);
    }

    public function testEmptyEnvironmentCannotFallBackToConfiguredSecret(): void
    {
        putenv('STU_REALTIME_SECRET=');
        $config = new Config([]);
        $config->set('game.map.encryptionKey', str_repeat('a', 64));
        $this->expectException(InvalidArgumentException::class);
        new StarmapRealtimeTokenFactory($config)->create(101, 2);
    }

    public function testDatabaseKeyCannotBeReused(): void
    {
        $secret = str_repeat('a', 64);
        $config = new Config([]);
        $config->set('game.map.encryptionKey', $secret);
        $config->set('db.database', $secret);
        $this->expectException(InvalidArgumentException::class);
        new StarmapRealtimeTokenFactory($config)->create(101, 2);
    }
}
