<?php

declare(strict_types=1);

namespace Stu\Component\Anomaly\Type;

use DateTime;
use Stu\Component\Anomaly\AnomalyCreationInterface;
use Stu\Module\Control\StuTime;
use Stu\Orm\Entity\Anomaly;
use Stu\Orm\Entity\AnomalyType;
use Stu\Orm\Entity\Layer;
use Stu\Orm\Entity\Map;
use Stu\Orm\Entity\MapFieldType;
use Stu\Orm\Repository\LayerRepositoryInterface;
use Stu\Orm\Repository\MapRepositoryInterface;
use Stu\Orm\Repository\StorageRepositoryInterface;
use Stu\StuTestCase;

class AdventDoorHandlerTest extends StuTestCase
{
    public function testExistingDoorMovesOncePerDayEvenIfTheMidnightTickWasMissed(): void
    {
        $stuTime = $this->mock(StuTime::class);
        $stuTime->shouldReceive('dateTime')
            ->times(3)
            ->andReturn(
                new DateTime('2026-12-02 12:00'),
                new DateTime('2026-12-02 15:00'),
                new DateTime('2026-12-03 00:00')
            );

        $type = $this->mock(AnomalyType::class);
        $type->shouldReceive('getId')->andReturn(AnomalyTypeEnum::SPECIAL_ADVENT_DOOR->value);
        $fieldType = new MapFieldType();
        $original = new Map();
        $occupied = new Map();
        $occupied->setFieldType($fieldType);
        $firstDestination = new Map();
        $firstDestination->setFieldType($fieldType);
        $secondDestination = new Map();
        $secondDestination->setFieldType($fieldType);
        $door = new Anomaly()->setAnomalyType($type)->setLocation($original);
        new Anomaly()->setAnomalyType($type)->setLocation($occupied);

        $layer = new Layer();
        $layerRepository = $this->mock(LayerRepositoryInterface::class);
        $layerRepository->shouldReceive('getDefaultLayer')->twice()->andReturn($layer);
        $mapRepository = $this->mock(MapRepositoryInterface::class);
        $mapRepository->shouldReceive('getRandomPassableUnoccupiedWithoutDamage')
            ->with($layer)
            ->times(4)
            ->andReturn($original, $occupied, $firstDestination, $secondDestination);

        $handler = new AdventDoorHandler(
            $mapRepository,
            $layerRepository,
            $this->mock(AnomalyCreationInterface::class),
            $this->mock(StorageRepositoryInterface::class),
            $stuTime
        );

        $handler->handleSpacecraftTick($door);
        self::assertSame($firstDestination, $door->getLocation());
        self::assertSame('2026-12-02', $door->getData());

        $handler->handleSpacecraftTick($door);
        self::assertSame($firstDestination, $door->getLocation());

        $handler->handleSpacecraftTick($door);
        self::assertSame($secondDestination, $door->getLocation());
        self::assertSame('2026-12-03', $door->getData());
    }
}
