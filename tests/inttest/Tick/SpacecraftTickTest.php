<?php

declare(strict_types=1);

namespace Stu\Tick;

use Doctrine\ORM\EntityManagerInterface;
use Mockery;
use Stu\ActionTestCase;
use Stu\Module\Tick\Spacecraft\SpacecraftTickManagerInterface;
use Stu\Orm\Entity\Anomaly;
use Stu\Orm\Entity\Spacecraft;
use Stu\Orm\Repository\ColonyShipRepairRepositoryInterface;

class SpacecraftTickTest extends ActionTestCase
{
    public function testExecution(): void
    {
        $dic = $this->getContainer();

        $colonyshipRepairRepoMock = $this->mock(ColonyShipRepairRepositoryInterface::class);
        $colonyshipRepairRepoMock->shouldReceive('getMostRecentJobs')
            ->with(Mockery::any())
            ->andReturn([]);
        $dic->setAdditionalService(ColonyShipRepairRepositoryInterface::class, $colonyshipRepairRepoMock);

        $entityManager = $dic->get(EntityManagerInterface::class);
        $entityManager->wrapInTransaction(
            fn () => $dic->get(SpacecraftTickManagerInterface::class)->work(false)
        );

        $entityManager->clear();
        $door = $entityManager->find(Anomaly::class, 1);
        self::assertInstanceOf(Anomaly::class, $door);
        self::assertSame('2024-11-21', $door->getData());
        self::assertNotNull($door->getLocation());
        self::assertNotSame(15247, $door->getLocation()->getId());

        $this->assertEntity(42, Spacecraft::class, ['crewCount' => 0]);
    }
}
