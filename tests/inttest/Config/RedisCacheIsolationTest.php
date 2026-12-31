<?php

declare(strict_types=1);

namespace Stu\Config;

use Psr\Cache\CacheItemPoolInterface;
use Redis;
use Stu\Component\Cache\CacheProvider;
use Stu\Module\Config\Model\CacheSettingsInterface;
use Stu\Module\Config\Model\DbSettingsInterface;
use Stu\Module\Config\StuConfigInterface;
use Stu\StuTestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class RedisCacheIsolationTest extends StuTestCase
{
    public function testClearingOneCachePreservesOtherInstancesAndRealtimeData(): void
    {
        $finder = new ExecutableFinder();
        $binary = $finder->find('redis-server') ?? $finder->find('valkey-server');
        if ($binary === null) {
            self::markTestSkipped('Für den isolierten Test wird Redis oder Valkey benötigt');
        }

        $dir = sys_get_temp_dir() . '/stu-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($dir, 0700));
        $socket = $dir . '/redis.sock';
        $server = new Process([
            $binary, '--port', '0', '--unixsocket', $socket, '--unixsocketperm', '700',
            '--save', '', '--appendonly', 'no', '--dir', $dir
        ]);
        try {
            $server->start();
            for ($i = 0; $i < 300 && $server->isRunning() && !file_exists($socket); ++$i) {
                usleep(10000);
            }
            self::assertFileExists($socket);
            $client = new Redis();
            self::assertTrue($client->connect($socket));
            $live = $this->pool($socket, 'stu');
            $dev = $this->pool($socket, 'studev');
            $keys = [
                'stu:realtime:starmap:spacecraft',
                'studev:realtime:starmap:spacecraft',
                'stu:stu:lss3d:ticket:test',
                'studev:studev:lss3d:arena:queue'
            ];
            foreach ($keys as $key) {
                $client->set($key, 'active');
            }
            foreach ([[$dev, $live], [$live, $dev]] as [$cleared, $other]) {
                self::assertTrue($other->save($other->getItem('metadata')->set('other')));
                self::assertTrue($cleared->save($cleared->getItem('metadata')->set('current')));
                self::assertTrue($cleared->clear());
                self::assertFalse($cleared->hasItem('metadata'));
                self::assertSame('other', $other->getItem('metadata')->get());
                foreach ($keys as $key) {
                    self::assertSame('active', $client->get($key), $key);
                }
            }
        } finally {
            $server->stop();
            if (file_exists($socket)) {
                unlink($socket);
            }
            rmdir($dir);
        }
    }

    private function pool(string $socket, string $database): CacheItemPoolInterface
    {
        $cache = $this->mock(CacheSettingsInterface::class);
        $cache->shouldReceive('getRedisSocket')->andReturn($socket);
        $db = $this->mock(DbSettingsInterface::class);
        $db->shouldReceive('getDatabase')->andReturn($database);
        $config = $this->mock(StuConfigInterface::class);
        $config->shouldReceive('getCacheSettings')->andReturn($cache);
        $config->shouldReceive('getDbSettings')->andReturn($db);
        return new CacheProvider($config)->getRedisCachePool();
    }
}
