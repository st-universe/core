<?php

declare(strict_types=1);

namespace Stu\Config;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\CommitFailedRollbackOnly;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use request;
use RuntimeException;
use Stu\Component\Game\ModuleEnum;
use Stu\Lib\Session\SessionInterface;
use Stu\Module\Control\Component\CallbackExecution;
use Stu\Module\Control\Component\ViewExecution;
use Stu\Module\Control\ComponentSetupInterface;
use Stu\Module\Control\GameController;
use Stu\Module\Control\GameModuleAccessCheckerInterface;
use Stu\Module\Control\GameResponseFinalizer;
use Stu\Module\Control\GameStateInterface;
use Stu\Module\Control\GameUserRoleCheckerInterface;
use Stu\Module\Control\MaintenanceLoginExecutorInterface;
use Stu\Module\Control\Render\GameTwigRendererInterface;
use Stu\Module\Control\Router\FallbackRouterInterface;
use Stu\Module\Control\UserLockCheckerInterface;
use Stu\Module\Game\Lib\GameTurnProviderInterface;
use Stu\Module\Twig\TwigPageInterface;
use Stu\Orm\Entity\GameRequest;

final class GameRequestTransactionTest extends TestCase
{
    private Connection $connection;
    private string $databasePath;

    #[Override]
    protected function setUp(): void
    {
        request::setMockVars(['id' => 42, 'B_ATTACK_SPACECRAFT' => 1, 'sstr' => 'used-token']);
        $path = tempnam(sys_get_temp_dir(), 'stu-combat-response-');
        self::assertIsString($path);
        $this->databasePath = $path;
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $path]);
        $this->connection->executeStatement('PRAGMA foreign_keys = ON');
        $this->connection->executeStatement('CREATE TABLE battle (hull INTEGER PRIMARY KEY)');
        $this->connection->executeStatement('INSERT INTO battle VALUES (100)');
        $this->connection->executeStatement('CREATE TABLE action_tokens (value TEXT NOT NULL)');
        $this->connection->executeStatement("INSERT INTO action_tokens VALUES ('used-token')");
        $this->connection->executeStatement('CREATE TABLE page (prepared INTEGER NOT NULL)');
        $this->connection->executeStatement('INSERT INTO page VALUES (0)');
        $this->connection->executeStatement('CREATE TABLE render_reference (hull INTEGER REFERENCES battle(hull) DEFERRABLE INITIALLY DEFERRED)');
    }

    #[Override]
    protected function tearDown(): void
    {
        request::setMockVars(null);
        if (isset($this->connection)) {
            $this->connection->close();
        }
        if (isset($this->databasePath)) {
            unlink($this->databasePath);
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function responseFailures(): iterable
    {
        yield 'render throws' => [false];
        yield 'render transaction cannot commit' => [true];
    }

    #[DataProvider('responseFailures')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testCommittedCombatReturnsNoContentWhenTheResponseFails(bool $commitFails): void
    {
        $renderError = new RuntimeException('render failure with internal details');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            'Response failed after combat commit',
            self::callback(static function (array $context) use ($commitFails, $renderError): bool {
                return $context['request_id'] === 'req-42'
                    && ($commitFails ? $context['exception'] instanceof ForeignKeyConstraintViolationException : $context['exception'] === $renderError);
            })
        );

        $transaction = $this->transaction($logger, function () use ($commitFails, $renderError): string {
            $this->connection->executeStatement('UPDATE page SET prepared = 1');
            echo '<div>incomplete render output</div>';
            if (!$commitFails) {
                throw $renderError;
            }
            $this->connection->executeStatement('INSERT INTO render_reference VALUES (999)');
            return '<div>main output</div>';
        });

        $html = $this->runAndCapture($transaction);

        self::assertSame('', $html);
        self::assertSame(204, http_response_code());
        self::assertSame(60, (int) $this->connection->fetchOne('SELECT hull FROM battle'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM action_tokens'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT prepared FROM page'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM render_reference'));
        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testSuccessfulResponseIsEmittedWithoutFallbackAfterTheTransactionCommits(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $transaction = $this->transaction($logger, function (): string {
            $this->connection->executeStatement('UPDATE page SET prepared = 1');
            return '<div>normal response</div>';
        });

        self::assertSame('<div>normal response</div>', $this->runAndCapture($transaction));
        self::assertSame(60, (int) $this->connection->fetchOne('SELECT hull FROM battle'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT prepared FROM page'));
        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testFailureBeforeCombatCommitPropagatesAndKeepsTheActionUnused(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $transaction = $this->transaction($logger, static fn (): never => self::fail('Must not render'), true);
        $this->expectException(CommitFailedRollbackOnly::class);

        try {
            $this->runAndCapture($transaction);
        } finally {
            self::assertSame(100, (int) $this->connection->fetchOne('SELECT hull FROM battle'));
            self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM action_tokens'));
            self::assertFalse($this->connection->isTransactionActive());
        }
    }

    private function transaction(LoggerInterface $logger, Closure $render, bool $failCombatCommit = false): GameRequestTransaction
    {
        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new AttributeDriver([]));
        $configuration->enableNativeLazyObjects(true);
        $entityManager = new EntityManager($this->connection, $configuration);
        $twigPage = $this->createStub(TwigPageInterface::class);
        $twigPage->method('isTemplateSet')->willReturn(true);
        $renderer = $this->createStub(GameTwigRendererInterface::class);
        $renderer->method('render')->willReturnCallback($render);
        $moduleAccess = $this->createStub(GameModuleAccessCheckerInterface::class);
        $moduleAccess->method('isAllowed')->willReturn(true);
        $callback = $this->createStub(CallbackExecution::class);
        $callback->method('execute')->willReturnCallback(function (ModuleEnum $module, GameController $game) use ($failCombatCommit): void {
            $game->getGameData()->commitBeforeRendering = true;
            $this->connection->executeStatement('UPDATE battle SET hull = 60');
            $this->connection->executeStatement('DELETE FROM action_tokens');
            if ($failCombatCommit) {
                $this->connection->setRollbackOnly();
            }
        });

        $game = new GameController(
            $this->createStub(SessionInterface::class),
            $this->createStub(UserLockCheckerInterface::class),
            $moduleAccess,
            $this->createStub(MaintenanceLoginExecutorInterface::class),
            $callback,
            $this->createStub(ViewExecution::class),
            $this->createStub(GameUserRoleCheckerInterface::class),
            new GameResponseFinalizer($twigPage, $this->createStub(ComponentSetupInterface::class), $renderer, $entityManager),
            $this->createStub(FallbackRouterInterface::class),
            $this->createStub(GameStateInterface::class),
            $this->createStub(GameTurnProviderInterface::class)
        );
        $runner = $this->createStub(GameRequestRunnerInterface::class);
        $runner->method('run')->willReturnCallback(static function (ModuleEnum $module) use ($game): void {
            $game->main($module, (new GameRequest())->setRequestId('req-42'));
            self::assertSame('', ob_get_contents());
        });

        return new GameRequestTransaction($entityManager, $runner, $game, $logger);
    }

    private function runAndCapture(GameRequestTransaction $transaction): string
    {
        $level = ob_get_level();
        ob_start();
        try {
            $transaction->run(ModuleEnum::SHIP);
            self::assertSame($level + 1, ob_get_level());
            return (string) ob_get_contents();
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }
}
