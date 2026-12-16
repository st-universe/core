<?php

declare(strict_types=1);

namespace Stu\Action;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Stu\Component\Faction\FactionEnum;
use Stu\Config\ConfigStageEnum;
use Stu\Config\Init;
use Stu\Module\Control\ComponentSetupInterface;
use Stu\Module\Control\GameControllerInterface;
use Stu\Module\Control\GameData;
use Stu\Module\Control\GameResponseFinalizer;
use Stu\Module\Control\Render\GameTwigRendererInterface;
use Stu\Module\PlayerSetting\Lib\UserStateEnum;
use Stu\Module\Twig\TwigPageInterface;
use Stu\Orm\Entity\GameRequest;
use Stu\Orm\Entity\PirateWrath;
use Stu\Orm\Entity\User;
use Stu\Orm\Entity\UserLastAction;
use Stu\Orm\Entity\UserLock;
use Stu\Orm\Entity\UserReferer;
use Stu\Orm\Entity\UserRegistration;
use Stu\Orm\Repository\UserRepository;
use Throwable;

final class CombatResponseLockConcurrencyTest extends TestCase
{
    private EntityManagerInterface $source;

    /** @return iterable<string, array{bool, bool, bool}> */
    public static function combatScenarios(): iterable
    {
        yield 'shared target' => [false, false, false];
        yield 'render failure' => [true, false, false];
        yield 'destroyed shared target' => [false, true, false];
        yield 'reciprocal attacks' => [false, false, true];
        yield 'reciprocal attack after losing the attacking ship' => [false, true, true];
    }

    #[DataProvider('combatScenarios')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testQueuedAttackSeesCommittedCombatStateWhileThePreviousResponseRenders(
        bool $failRendering,
        bool $destroyTarget,
        bool $reciprocal
    ): void {
        $this->source = Init::getContainer(ConfigStageEnum::DEVELOPMENT)->get(EntityManagerInterface::class);
        $connection = $this->source->getConnection();
        $this->requireLocalPostgres($connection);
        $schema = 'core_combat_response_' . bin2hex(random_bytes(8));
        $quotedSchema = $connection->quoteIdentifier($schema);
        $connection->executeStatement('CREATE SCHEMA ' . $quotedSchema);
        try {
            $this->setUpCombat($this->manager($schema));
            $connection->close();
            $this->checkConcurrentResponse($schema, $failRendering, $destroyTarget, $reciprocal);
        } finally {
            $connection->executeStatement('DROP SCHEMA ' . $quotedSchema . ' CASCADE');
            $connection->close();
        }
    }

    private function requireLocalPostgres(Connection $connection): void
    {
        if (!in_array($connection->getParams()['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true)) {
            self::markTestSkipped('Der Parallelzugriffstest benötigt einen lokalen PostgreSQL-Server');
        }
        try {
            if (!$connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
                self::markTestSkipped('Der Parallelzugriffstest benötigt PostgreSQL');
            }
            $connection->getNativeConnection();
        } catch (ConnectionException) {
            self::markTestSkipped('Für den Parallelzugriffstest ist kein lokaler PostgreSQL-Server verfügbar');
        }
    }

    private function manager(string $schema): EntityManagerInterface
    {
        $connection = DriverManager::getConnection($this->source->getConnection()->getParams());
        $connection->executeStatement('SET search_path TO ' . $connection->quoteIdentifier($schema));
        $connection->executeStatement("SET statement_timeout = '5s'");

        return new EntityManager($connection, $this->source->getConfiguration());
    }

    private function setUpCombat(EntityManagerInterface $em): void
    {
        $connection = $em->getConnection();
        $schema = new SchemaTool($em)->getSchemaFromMetadata(array_map(
            $em->getClassMetadata(...),
            [User::class, UserRegistration::class, UserLastAction::class, UserLock::class, UserReferer::class, PirateWrath::class]
        ));
        foreach ($schema->getTables() as $table) {
            foreach ($table->getForeignKeys() as $foreignKey) {
                $table->removeForeignKey($foreignKey->getName());
            }
        }
        foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
        foreach ([260 => 'Defender', 261 => 'First attacker', 262 => 'Second attacker'] as $id => $name) {
            $connection->executeStatement(
                "INSERT INTO stu_user (id, username, faction_id, state, kn_lez, vac_active, vac_request_date, description, sessiondata, prestige, deals)
                 VALUES (?, ?, ?, ?, 0, FALSE, 0, '', '', 0, FALSE)",
                [$id, $name, FactionEnum::FACTION_FEDERATION->value, UserStateEnum::ACTIVE->value]
            );
        }
        $connection->executeStatement('CREATE TABLE combat_target (id INTEGER PRIMARY KEY, hull INTEGER NOT NULL)');
        $connection->executeStatement('INSERT INTO combat_target VALUES (1, 100), (2, 100)');
        $connection->executeStatement('CREATE TABLE combat_response (prepared BOOLEAN NOT NULL)');
        $connection->executeStatement('INSERT INTO combat_response VALUES (FALSE)');
        $connection->close();
    }

    private function checkConcurrentResponse(string $schema, bool $failRendering, bool $destroyTarget, bool $reciprocal): void
    {
        $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertIsArray($sockets);
        foreach ($sockets as $socket) {
            stream_set_timeout($socket, 5);
        }
        $pid = pcntl_fork();
        self::assertNotSame(-1, $pid);
        if ($pid === 0) {
            fclose($sockets[0]);
            $this->runFirstRequest($schema, $sockets[1], $failRendering, $destroyTarget);
        }
        fclose($sockets[1]);

        $em = $this->manager($schema);
        $connection = $em->getConnection();
        $users = new UserRepository($em, $em->getClassMetadata(User::class));
        try {
            $this->expectSignal($sockets[0], 'attack pending');
            self::assertSame(100, $connection->fetchOne('SELECT hull FROM combat_target WHERE id = 1'));
            $connection->beginTransaction();
            $connection->executeStatement("SET LOCAL lock_timeout = '4s'");
            fwrite($sockets[0], $connection->fetchOne('SELECT pg_backend_pid()') . "\n");
            $users->lockUsersForUpdate($reciprocal ? [261, 260] : [260, 262]);
            $this->expectSignal($sockets[0], 'render pending');

            self::assertSame('Defender after combat', $connection->fetchOne('SELECT username FROM stu_user WHERE id = 260'));
            self::assertFalse($connection->fetchOne('SELECT prepared FROM combat_response'));
            $targetId = $reciprocal ? 2 : 1;
            $attackerHull = $reciprocal ? $connection->fetchOne('SELECT hull FROM combat_target WHERE id = 1') : 100;
            if ($reciprocal) {
                self::assertSame($destroyTarget ? false : 60, $attackerHull);
            }
            self::assertSame(
                $reciprocal ? 100 : ($destroyTarget ? false : 60),
                $connection->fetchOne('SELECT hull FROM combat_target WHERE id = ?', [$targetId])
            );
            $affected = $attackerHull === false
                ? 0
                : $connection->executeStatement('UPDATE combat_target SET hull = hull - 20 WHERE id = ?', [$targetId]);
            self::assertSame(
                $destroyTarget ? 0 : 1,
                $affected
            );
            $connection->commit();

            fwrite($sockets[0], "finish\n");
            $this->expectSignal($sockets[0], $failRendering ? 'render rolled back' : 'render committed');
            self::assertSame(
                $reciprocal ? ($destroyTarget ? 100 : 80) : ($destroyTarget ? false : 40),
                $connection->fetchOne('SELECT hull FROM combat_target WHERE id = ?', [$targetId])
            );
            self::assertSame(!$failRendering, $connection->fetchOne('SELECT prepared FROM combat_response'));
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $connection->close();
            fclose($sockets[0]);
            pcntl_waitpid($pid, $status);
        }
        self::assertTrue(pcntl_wifexited($status));
        self::assertSame(0, pcntl_wexitstatus($status));
    }

    /** @param resource $socket */
    private function runFirstRequest(string $schema, mixed $socket, bool $failRendering, bool $destroyTarget): never
    {
        $em = $this->manager($schema);
        $connection = $em->getConnection();
        $renderError = new RuntimeException('render failed');
        $renderer = $this->createStub(GameTwigRendererInterface::class);
        $renderer->method('render')->willReturnCallback(function () use ($connection, $socket, $failRendering, $renderError): string {
            $connection->executeStatement('UPDATE combat_response SET prepared = TRUE');
            fwrite($socket, "render pending\n");
            $this->expectSignal($socket, 'finish');
            if ($failRendering) {
                throw $renderError;
            }
            return 'rendered';
        });
        $gameData = new GameData();
        $gameData->commitBeforeRendering = true;
        $game = $this->createStub(GameControllerInterface::class);
        $game->method('getGameData')->willReturn($gameData);
        $twig = $this->createStub(TwigPageInterface::class);
        $twig->method('isTemplateSet')->willReturn(true);
        $finalizer = new GameResponseFinalizer($twig, $this->createStub(ComponentSetupInterface::class), $renderer, $em);
        $users = new UserRepository($em, $em->getClassMetadata(User::class));

        try {
            $result = $em->wrapInTransaction(function () use ($users, $connection, $socket, $finalizer, $game, $destroyTarget): string {
                $users->lockUsersForUpdate([260, 261]);
                $defender = $users->find(260);
                self::assertInstanceOf(User::class, $defender);
                $defender->setUsername('Defender after combat');
                $connection->executeStatement($destroyTarget
                    ? 'DELETE FROM combat_target WHERE id = 1'
                    : 'UPDATE combat_target SET hull = 60 WHERE id = 1');
                fwrite($socket, "attack pending\n");
                $waiterPid = (int) fgets($socket);
                self::assertGreaterThan(0, $waiterPid);
                $this->waitForQueuedAttack($connection, $waiterPid);
                return $finalizer->finalize($game, new GameRequest());
            });
            self::assertFalse($failRendering);
            self::assertSame('rendered', $result);
            fwrite($socket, "render committed\n");
        } catch (Throwable $error) {
            if ($error !== $renderError) {
                fwrite($socket, $error->getMessage() . "\n");
                exit(1);
            }
            fwrite($socket, "render rolled back\n");
        } finally {
            $connection->close();
            fclose($socket);
        }
        exit(0);
    }

    private function waitForQueuedAttack(Connection $connection, int $waiterPid): void
    {
        $deadline = hrtime(true) + 3_000_000_000;
        do {
            if ($connection->fetchOne('SELECT pg_backend_pid() = ANY(pg_blocking_pids(CAST(? AS INTEGER)))', [$waiterPid])) {
                return;
            }
            usleep(10_000);
        } while (hrtime(true) < $deadline);

        self::fail('Der zweite Angriff wartet nicht auf die Sperre des ersten Angriffs');
    }

    /** @param resource $socket */
    private function expectSignal(mixed $socket, string $expected): void
    {
        $line = fgets($socket);
        self::assertNotFalse($line);
        self::assertSame($expected, trim($line));
    }
}
