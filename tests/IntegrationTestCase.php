<?php

declare(strict_types=1);

namespace Stu;

use DateTime;
use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\PhpFile;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Tools\Console\Command\MigrateCommand;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Console\Command\SchemaTool\DropCommand;
use Doctrine\ORM\Tools\Console\ConsoleRunner;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\SingleManagerProvider;
use Mockery;
use ReflectionClass;
use Stu\Component\Asset\AssetVersioningInterface;
use Stu\Component\Database\AchievementManager;
use Stu\Component\Game\ModuleEnum;
use Stu\Config\ConfigStageEnum;
use Stu\Config\Init;
use Stu\Config\StuContainer;
use Stu\Lib\Component\ComponentRegistrationInterface;
use Stu\Lib\Session\PasswordHasher;
use Stu\Lib\Session\PasswordHasherInterface;
use Stu\Lib\Session\SessionInterface;
use Stu\Lib\Session\SessionStorageInterface;
use Stu\Lib\Session\SessionStringFactoryInterface;
use Stu\Module\Config\StuConfigInterface;
use Stu\Module\Control\BenchmarkResultInterface;
use Stu\Module\Control\ControllerInterface;
use Stu\Module\Control\GameControllerInterface;
use Stu\Module\Control\StuRandom;
use Stu\Module\Control\StuTime;
use Stu\Module\Spacecraft\Lib\SpacecraftLoader;
use Stu\Orm\Repository\UserRepositoryInterface;
use Stu\Orm\Transaction\ReopeningEntityManager;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StringInput;

abstract class IntegrationTestCase extends StuTestCase
{
    private const string INTTEST_MIGRATIONS_CONFIG_PATH = 'config/migrations/inttest.php';

    protected static ?TestSession $testSession = null;

    protected static bool $isSchemaInitializationNeeded = true;
    private static ?StuContainer $INTTEST_CONTAINER = null;

    #[\Override]
    public function setUp(): void
    {
        // StuLogger::logf('IntegrationTestCase::setUp() called for %s - %s', get_class($this), $this->nameWithDataSet());
        $this->clearTickLocks();
        $this->initializeSchemaAndTestdataIfNeeded();
        $this->setupTestSession();
        $this->setupServiceMocks();
    }

    #[\Override]
    public function tearDown(): void
    {
        $dic = $this->getContainer();
        $dic->get(GameControllerInterface::class)->resetGameData();
        $dic->get(ComponentRegistrationInterface::class)->resetComponents();
        AchievementManager::reset();
        SpacecraftLoader::clearCache();
    }

    public static function tearDownAfterClass(): void
    {
        StuMocks::get()->reset();
    }

    private function setupTestSession(): void
    {
        self::$testSession->getUser()?->setSessiondata('');
    }

    /**
     * @param array<string, mixed> $requestVars
     */
    protected function getModuleOfController(ControllerInterface $controller, array $requestVars): ModuleEnum
    {
        return (isset($requestVars['view']) && is_string($requestVars['view'])
            ? ModuleEnum::tryFrom($requestVars['view'])
            : null)
            ?? $this->getViewControllerModuleInfo($controller)['modules'][0]
            ?? throw new \LogicException('ViewController has no ModuleEnum mapping');
    }

    /**
     * @return array{folder: string, modules: list<ModuleEnum>}
     */
    private function getViewControllerModuleInfo(string|ControllerInterface $viewController): array
    {
        $className = is_string($viewController) ? $viewController : $viewController::class;
        $namespaceParts = explode('\\', new ReflectionClass($className)->getNamespaceName());

        if (($namespaceParts[0] ?? null) !== 'Stu' || ($namespaceParts[1] ?? null) !== 'Module' || !isset($namespaceParts[2])) {
            throw new \InvalidArgumentException(sprintf('Cannot determine module folder for %s', $className));
        }

        $folder = $namespaceParts[2];
        $folderName = strtoupper($folder);
        $moduleNames = match ($folderName) {
            'MESSAGE' => ['PM'],
            'PLAYERPROFILE' => ['USERPROFILE'],
            'PLAYERSETTING' => ['OPTIONS'],
            default => [$folderName]
        };
        $modules = array_values(array_filter(
            ModuleEnum::cases(),
            static fn (ModuleEnum $module): bool => in_array($module->name, $moduleNames, true)
                || $module->getCommonModule() === $folderName
        ));

        if ($modules === []) {
            throw new \InvalidArgumentException(sprintf('No ModuleEnum mapping found for module folder %s', $folder));
        }

        return ['folder' => $folder, 'modules' => $modules];
    }

    private function setupServiceMocks(): IntegrationTestCase
    {
        $dic = $this->getContainer();

        $sessionStringFactoryMock = $this->mock(SessionStringFactoryInterface::class);
        $sessionStringFactoryMock->shouldReceive('createSessionString')
            ->zeroOrMoreTimes()
            ->andReturn('MOCKED_SESSIONSTRING');

        $stuRandomMock = $this->mock(StuRandom::class);
        $stuRandomMock->shouldReceive('rand')
            ->zeroOrMoreTimes()
            ->andReturn(1);
        $stuRandomMock->shouldReceive('randomKeyOfProbabilities')
            ->zeroOrMoreTimes()
            ->andReturn(0);
        $stuRandomMock->shouldReceive('uniqid')
            ->zeroOrMoreTimes()
            ->andReturn('MOCKED_UNIQUEID');
        $stuRandomMock->shouldReceive('array_rand')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function (array $array): int|string {
                $keys = array_keys($array);
                return $keys[0];
            });

        $stuTimeMock = $this->mock(StuTime::class);
        $stuTimeMock->shouldReceive('time')
            ->zeroOrMoreTimes()
            ->andReturn(1732214228);
        $stuTimeMock->shouldReceive('dateTime')
            ->zeroOrMoreTimes()
            ->andReturnUsing(static fn (): DateTime => new DateTime('@1732214228'));
        $stuTimeMock->shouldReceive('date')
            ->with('d M Y')
            ->zeroOrMoreTimes()
            ->andReturn('21 Nov 2024');
        $stuTimeMock->shouldReceive('date')
            ->with('M, d Y G:i:s')
            ->zeroOrMoreTimes()
            ->andReturn('Nov, 21 2024 14:30:45');
        $stuTimeMock->shouldReceive('transformToStuDate')
            ->with(Mockery::any())
            ->zeroOrMoreTimes()
            ->andReturn('21.07.2394');
        $stuTimeMock->shouldReceive('transformToStuDateTime')
            ->with(Mockery::any())
            ->zeroOrMoreTimes()
            ->andReturn('21.07.2394 11:30');

        $benchmarkResultMock = $this->mock(BenchmarkResultInterface::class);
        $benchmarkResultMock->shouldReceive('getResult')
            ->zeroOrMoreTimes()
            ->andReturn([
                'executionTime' => '4.203s',
                'memoryPeakUsage' => '42.77Mb'
            ]);

        $dic
            ->setAdditionalService(SessionStringFactoryInterface::class, $sessionStringFactoryMock)
            ->setAdditionalService(StuRandom::class, $stuRandomMock)
            ->setAdditionalService(StuTime::class, $stuTimeMock)
            ->setAdditionalService(BenchmarkResultInterface::class, $benchmarkResultMock);

        return $this;
    }

    private function initializeSchemaAndTestdataIfNeeded(): void
    {
        if (self::$isSchemaInitializationNeeded) {

            /** @var ReopeningEntityManager */
            $em = $this->getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            $em->getConnection()->close();
            $em->reset();
            self::$testSession?->setUser(null);
            $this->getContainer()->get(SessionStorageInterface::class)->reset();
            gc_collect_cycles();

            if (($em->getConnection()->getParams()['memory'] ?? false) !== true) {
                $this->dropSchema();
            }
            $this->initializeSchemaAndTestData();

            self::$isSchemaInitializationNeeded = false;
        }
    }

    private function clearTickLocks(): void
    {
        $tempDir = rtrim($this->getContainer()->get(StuConfigInterface::class)->getGameSettings()->getTempDir(), '/\\');
        if ($tempDir === '') {
            return;
        }

        foreach (['shipGroup_*.lock', 'colonyGroup_*.lock'] as $pattern) {
            $files = glob(sprintf('%s/%s', $tempDir, $pattern));
            if ($files === false) {
                continue;
            }

            foreach ($files as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    private function dropSchema(): void
    {
        $this->runCommand(DropCommand::class, "orm:schema-tool:drop --force --full-database --quiet");
    }

    private function initializeSchemaAndTestData(): IntegrationTestCase
    {
        $this->runCommandWithDependencyFactory(
            MigrateCommand::class,
            new StringInput(sprintf(
                "migrate --configuration=\"%s\" --all-or-nothing --allow-no-migration --no-interaction --quiet", // -vv",
                self::INTTEST_MIGRATIONS_CONFIG_PATH
            ))
        );

        return $this;
    }

    protected function runCommand(string $commandClass, string $input): void
    {
        $dic = $this->getContainer();
        $entityManagerProvider = new SingleManagerProvider($dic->get(EntityManagerInterface::class));

        $application = ConsoleRunner::createApplication(
            $entityManagerProvider,
            [new $commandClass($entityManagerProvider)]
        );

        $application->setAutoExit(false);
        $exitCode = $application->run(new StringInput($input));

        if ($exitCode !== 0) {
            throw new TestExecutionException(sprintf('Could not execute %s!', $input));
        }
    }

    private function runCommandWithDependencyFactory(string $command, InputInterface $input): void
    {
        $dic = $this->getContainer();
        $entityManager = $dic->get(EntityManagerInterface::class);

        $entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($command, $input): void {

            $entityManagerProvider = new SingleManagerProvider($entityManager);
            $config = new PhpFile(self::INTTEST_MIGRATIONS_CONFIG_PATH);
            $dependencyFactory = DependencyFactory::fromEntityManager(
                $config,
                new ExistingEntityManager($entityManager)
            );
            $application = ConsoleRunner::createApplication(
                $entityManagerProvider,
                [new $command($dependencyFactory)]
            );

            $application->setAutoExit(false);
            if ($application->run($input) !== 0) {
                throw new TestExecutionException(sprintf('Could not execute %s!', $command));
            }
        });
    }

    protected function getContainer(): StuContainer
    {
        if (self::$INTTEST_CONTAINER === null) {
            self::$INTTEST_CONTAINER = Init::getContainer(ConfigStageEnum::INTEGRATION_TEST, true);
            self::$INTTEST_CONTAINER->set(PasswordHasherInterface::class, new PasswordHasher(4));
            self::$testSession ??= new TestSession(self::$INTTEST_CONTAINER->get(UserRepositoryInterface::class));
            self::$INTTEST_CONTAINER->set(SessionInterface::class, self::$testSession);
            self::$INTTEST_CONTAINER->set(AssetVersioningInterface::class, new class () implements AssetVersioningInterface {
                public function rewrite(string $html): string
                {
                    return $html;
                }
            });
        }

        return self::$INTTEST_CONTAINER;
    }
}
