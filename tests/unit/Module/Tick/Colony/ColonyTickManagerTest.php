<?php

declare(strict_types=1);

namespace Stu\Module\Tick\Colony;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Mockery\MockInterface;
use Stu\Component\Colony\ColonyFunctionManagerInterface;
use Stu\Component\Crew\CrewCountRetrieverInterface;
use Stu\Component\Player\CrewLimitCalculatorInterface;
use Stu\Module\Colony\Lib\ColonyLibFactoryInterface;
use Stu\Module\Config\Model\DbSettingsInterface;
use Stu\Module\Config\StuConfigInterface;
use Stu\Module\Crew\Lib\CrewCreatorInterface;
use Stu\Module\Message\Lib\PrivateMessageSenderInterface;
use Stu\Module\Tick\Lock\LockManagerInterface;
use Stu\Module\Tick\Lock\LockTypeEnum;
use Stu\Orm\Repository\ColonyRepositoryInterface;
use Stu\Orm\Repository\CrewTrainingRepositoryInterface;
use Stu\StuTestCase;
use Ubench;

class ColonyTickManagerTest extends StuTestCase
{
    private MockInterface&ColonyTickInterface $colonyTick;
    private MockInterface&CrewCreatorInterface $crewCreator;
    private MockInterface&CrewTrainingRepositoryInterface $crewTrainingRepository;
    private MockInterface&ColonyRepositoryInterface $colonyRepository;
    private MockInterface&PrivateMessageSenderInterface $privateMessageSender;
    private MockInterface&CrewCountRetrieverInterface $crewCountRetriever;
    private MockInterface&LockManagerInterface $lockManager;
    private ColonyFunctionManagerInterface&MockInterface $colonyFunctionManager;
    private MockInterface&CrewLimitCalculatorInterface $crewLimitCalculator;
    private MockInterface&ColonyLibFactoryInterface $colonyLibFactory;
    private MockInterface&Ubench $benchmark;
    private MockInterface&StuConfigInterface $config;
    private MockInterface&EntityManagerInterface $entityManager;

    private ColonyTickManagerInterface $subject;

    #[\Override]
    protected function setUp(): void
    {
        $this->colonyTick = $this->mock(ColonyTickInterface::class);
        $this->crewCreator = $this->mock(CrewCreatorInterface::class);
        $this->crewTrainingRepository = $this->mock(CrewTrainingRepositoryInterface::class);
        $this->colonyRepository = $this->mock(ColonyRepositoryInterface::class);
        $this->privateMessageSender = $this->mock(PrivateMessageSenderInterface::class);
        $this->crewCountRetriever = $this->mock(CrewCountRetrieverInterface::class);
        $this->lockManager = $this->mock(LockManagerInterface::class);
        $this->colonyFunctionManager = $this->mock(ColonyFunctionManagerInterface::class);
        $this->crewLimitCalculator = $this->mock(CrewLimitCalculatorInterface::class);
        $this->colonyLibFactory = $this->mock(ColonyLibFactoryInterface::class);
        $this->benchmark = $this->mock(Ubench::class);
        $this->config = $this->mock(StuConfigInterface::class);
        $this->entityManager = $this->mock(EntityManagerInterface::class);

        $this->subject = new ColonyTickManager(
            $this->colonyTick,
            $this->crewCreator,
            $this->crewTrainingRepository,
            $this->colonyRepository,
            $this->privateMessageSender,
            $this->crewCountRetriever,
            $this->colonyFunctionManager,
            $this->crewLimitCalculator,
            $this->colonyLibFactory,
            $this->lockManager,
            $this->benchmark,
            $this->config,
            $this->entityManager
        );
    }

    public function testWorkExpectLockReleaseWhenError(): void
    {
        $groupId = 2;
        $groupCount = 3;

        static::expectException(Exception::class);

        $dbSettings = $this->mock(DbSettingsInterface::class);
        $this->config->shouldReceive('getDbSettings')->once()->andReturn($dbSettings);
        $dbSettings->shouldReceive('useSqlite')->once()->andReturnFalse();

        $connection = $this->mock(Connection::class);
        $this->entityManager->shouldReceive('getConnection')->once()->andReturn($connection);
        $connection->shouldReceive('isTransactionActive')->once()->andReturnTrue();

        $this->lockManager->shouldReceive('setLock')
            ->with($groupId, LockTypeEnum::COLONY_GROUP)
            ->once()->globally()->ordered();

        $this->colonyRepository->shouldReceive('lockBatchUsersForUpdate')
            ->with($groupId, $groupCount)
            ->once()->globally()->ordered();

        $this->colonyRepository->shouldReceive('getByBatchGroup')
            ->with($groupId, $groupCount)
            ->once()->globally()->ordered()
            ->andThrow(new Exception(''));

        $this->lockManager->shouldReceive('clearLock')
            ->with($groupId, LockTypeEnum::COLONY_GROUP)
            ->once()->globally()->ordered();

        $this->subject->work($groupId, $groupCount);
    }
}
