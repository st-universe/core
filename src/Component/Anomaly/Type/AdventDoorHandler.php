<?php

declare(strict_types=1);

namespace Stu\Component\Anomaly\Type;

use Stu\Component\Anomaly\AnomalyCreationInterface;
use Stu\Module\Commodity\CommodityTypeConstants;
use Stu\Module\Control\StuTime;
use Stu\Module\Spacecraft\Lib\Message\MessageCollectionInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Orm\Entity\Anomaly;
use Stu\Orm\Entity\Location;
use Stu\Orm\Entity\Map;
use Stu\Orm\Repository\LayerRepositoryInterface;
use Stu\Orm\Repository\MapRepositoryInterface;
use Stu\Orm\Repository\StorageRepositoryInterface;

final class AdventDoorHandler implements AnomalyHandlerInterface
{
    private const int ADVENT_DOOR_AMOUNT = 5;

    public function __construct(
        private MapRepositoryInterface $mapRepository,
        private LayerRepositoryInterface $layerRepository,
        private AnomalyCreationInterface $anomalyCreation,
        private StorageRepositoryInterface $storageRepository,
        private StuTime $stuTime
    ) {}

    /** create advent door anomalies on first of december */
    #[\Override]
    public function checkForCreation(): void
    {
        $now = $this->stuTime->dateTime();
        if ($now->format('m-d-H') !== '12-01-00') {
            return;
        }

        $this->storageRepository->truncateByCommodity(CommodityTypeConstants::COMMODITY_ADVENT_POINT);

        for ($i = 0; $i < self::ADVENT_DOOR_AMOUNT; $i++) {
            $this->anomalyCreation->create(
                AnomalyTypeEnum::SPECIAL_ADVENT_DOOR,
                $this->getRandomMap()
            )->setData($now->format('Y-m-d'));
        }
    }

    /** reset location */
    #[\Override]
    public function handleSpacecraftTick(Anomaly $anomaly): void
    {
        $today = $this->stuTime->dateTime()->format('Y-m-d');
        if ($anomaly->getData() === $today) {
            return;
        }

        $anomaly->setLocation($this->getRandomMap($anomaly->getLocation()))
            ->setData($today);
    }

    private function getRandomMap(?Location $previousLocation = null): Map
    {
        $layer = $this->layerRepository->getDefaultLayer();

        while (true) {
            $map = $this->mapRepository->getRandomPassableUnoccupiedWithoutDamage($layer);

            if ($map !== $previousLocation
                && !$map->isAnomalyForbidden()
                && !$map->hasAnomaly(AnomalyTypeEnum::SPECIAL_ADVENT_DOOR)
            ) {
                return $map;
            }
        }
    }

    #[\Override]
    public function handleIncomingSpacecraft(SpacecraftWrapperInterface $wrapper, Anomaly $anomaly, MessageCollectionInterface $messages): void
    {
        //not needed
    }

    #[\Override]
    public function letAnomalyDisappear(Anomaly $anomaly): void
    {
        //TODO
    }
}
