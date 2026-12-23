<?php

declare(strict_types=1);

namespace Stu\Tick;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use ReflectionProperty;
use Stu\IntegrationTestCase;
use Stu\Module\Colony\Lib\ColonyLibFactoryInterface;
use Stu\Orm\Entity\Building;
use Stu\Orm\Entity\BuildingCommodity;
use Stu\Orm\Entity\Commodity;
use Stu\Orm\Repository\BuildingCommodityRepositoryInterface;
use Stu\Orm\Repository\ColonyRepositoryInterface;
use Stu\Orm\Repository\PlanetFieldRepositoryInterface;

final class ChristmasProductionTest extends IntegrationTestCase
{
    public function testBuildingOutputMatchesTickAndDisplaysWithSeparateConsumers(): void
    {
        $container = $this->getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $colonies = $container->get(ColonyRepositoryInterface::class);
        $production = $container->get(BuildingCommodityRepositoryInterface::class);
        $colony = $colonies->find(42);
        self::assertNotNull($colony);
        $user = $colony->getUser();
        $field = $container->get(PlanetFieldRepositoryInterface::class)->getByColonyAndFieldIndex(42, 23);
        self::assertNotNull($field);
        $tick = $container->get(ColonyLibFactoryInterface::class)->createColonyCommodityProduction($colony);

        $requestTime = $_SERVER['REQUEST_TIME'];
        $em->beginTransaction();
        try {
            $field->setActive(1);
            $producer = $this->addBuildingCommodity($em, 82010100, 5, 10);
            $consumer = $this->addBuildingCommodity($em, 12345, 5, -10);
            $this->addBuildingCommodity($em, 82010100, 2, 5);
            $this->addBuildingCommodity($em, 12345, 2, -2);
            $this->addBuildingCommodity($em, 82010100, 31, 2);
            $this->addBuildingCommodity($em, 82010100, 36, 3);
            $this->addBuildingCommodity($em, 82010100, 1700, 1);
            $this->addBuildingCommodity($em, 82010100, 1712, 3);
            $em->flush();

            $_SERVER['REQUEST_TIME'] = new DateTimeImmutable('2026-12-24 00:00 Europe/Berlin')->getTimestamp();
            self::assertSame(30, $producer->getAmount());
            self::assertSame(-10, $consumer->getAmount());
            $amounts = $tick->getProduction();
            $overview = array_column(iterator_to_array($production->getProductionSumForAllUserColonies($user)), 'amount', 'commodity_id');
            foreach ([5 => 20, 2 => 23, 31 => 4, 36 => 6] as $id => $expected) {
                self::assertSame($expected, $amounts[$id]->getProduction());
                self::assertSame($expected, $overview[$id]);
            }
            self::assertSame(1, $amounts[1700]->getProduction());
            self::assertSame(15, $amounts[1712]->getProduction());
            self::assertSame(15, $production->getProductionByCommodityAndUser(1712, $user));
            $ranking = array_column($colonies->getColoniesProductionNetWorth(), 'sum', 'commodity_id');
            self::assertSame(30, $ranking[5]);

            $_SERVER['REQUEST_TIME'] = new DateTimeImmutable('2027-01-01 00:00 Europe/Berlin')->getTimestamp();
            self::assertSame(10, $producer->getAmount());
            self::assertSame(3, $production->getProductionByCommodityAndUser(1712, $user));
            $amounts = $tick->getProduction();
            self::assertSame(3, $amounts[2]->getProduction());
            self::assertSame(3, $amounts[36]->getProduction());
            self::assertArrayNotHasKey(5, $amounts);
        } finally {
            $_SERVER['REQUEST_TIME'] = $requestTime;
            $em->rollback();
            $em->clear();
        }
    }

    private function addBuildingCommodity(EntityManagerInterface $em, int $buildingId, int $commodityId, int $amount): BuildingCommodity
    {
        $entry = new BuildingCommodity()->setBuildingId($buildingId)->setCommodityId($commodityId)->setAmount($amount);
        new ReflectionProperty(BuildingCommodity::class, 'building')->setValue($entry, $em->getReference(Building::class, $buildingId));
        new ReflectionProperty(BuildingCommodity::class, 'commodity')->setValue($entry, $em->getReference(Commodity::class, $commodityId));
        $em->persist($entry);
        return $entry;
    }
}
