<?php

declare(strict_types=1);

namespace Stu\Orm\Repository;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query\ResultSetMapping;
use Stu\Component\Colony\ColonyFunctionManager;
use Stu\Lib\Colony\PlanetFieldHostInterface;
use Stu\Module\Commodity\CommodityTypeConstants;
use Stu\Orm\Entity\BuildingCommodity;
use Stu\Orm\Entity\Colony;
use Stu\Orm\Entity\ColonyClass;
use Stu\Orm\Entity\Commodity;
use Stu\Orm\Entity\PlanetCommodity;
use Stu\Orm\Entity\PlanetField;
use Stu\Orm\Entity\User;

/**
 * @extends EntityRepository<BuildingCommodity>
 */
final class BuildingCommodityRepository extends EntityRepository implements BuildingCommodityRepositoryInterface
{
    #[\Override]
    public function getByBuilding(int $buildingId): array
    {
        return $this->findBy([
            'buildings_id' => $buildingId
        ]);
    }

    #[\Override]
    public function getProductionByColony(PlanetFieldHostInterface $host, ColonyClass $colonyClass): array
    {
        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('commodity_id', 'commodity_id', 'integer');
        $rsm->addScalarResult('production', 'production', 'integer');
        $rsm->addScalarResult('pc', 'pc', 'integer');

        return $this->getEntityManager()
            ->createNativeQuery(
                sprintf(
                    'WITH production_data AS (
                        SELECT bc.commodity_id, %s AS production
                        FROM stu_colonies_fielddata b
                        JOIN stu_buildings_commodity bc ON bc.buildings_id = b.buildings_id
                        WHERE b.%s = :hostId AND b.aktiv = :state
                        GROUP BY bc.commodity_id
                    ),
                    planet_class_data AS (
                        SELECT commodity_id, count
                        FROM stu_planets_commodity
                        WHERE planet_classes_id = :colonyClassId
                    )
                    SELECT 
                        a.id AS commodity_id,
                        COALESCE(p.production, 0) AS production,
                        COALESCE(pcd.count, 0) AS pc
                    FROM stu_commodity a
                    LEFT JOIN production_data p ON p.commodity_id = a.id
                    LEFT JOIN planet_class_data pcd ON pcd.commodity_id = a.id
                    WHERE COALESCE(p.production, 0) != 0 OR COALESCE(pcd.count, 0) != 0
                    ORDER BY a.sort ASC',
                    BuildingProductionSum::expression(),
                    $host->getHostType()->getPlanetFieldHostColumnIdentifier()
                ),
                $rsm
            )
            ->setParameters([
                'state' => 1,
                'hostId' => $host->getId(),
                'colonyClassId' => $colonyClass->getId()
            ])
            ->getResult();
    }

    #[\Override]
    public function getProductionSumForAllUserColonies(User $user): iterable
    {
        $amount = BuildingProductionSum::expression() . ' + COALESCE(MAX(pc.count), 0)';

        return $this->getEntityManager()
            ->createQuery(sprintf(
                'SELECT c.id AS commodity_id, c.name AS commodity_name, %1$s AS amount
                FROM %2$s c
                JOIN %3$s col WITH col.user_id = :userId
                LEFT JOIN %4$s f WITH f.colony = col AND f.aktiv = :state
                LEFT JOIN %5$s bc WITH bc.commodity = c AND bc.building = f.building
                LEFT JOIN %6$s pc WITH pc.commodity_id = c.id AND pc.planet_classes_id = col.colonies_classes_id
                WHERE c.type = :commodityType
                GROUP BY c.id, c.name, c.sort
                HAVING %1$s != 0
                ORDER BY c.sort ASC',
                $amount,
                Commodity::class,
                Colony::class,
                PlanetField::class,
                BuildingCommodity::class,
                PlanetCommodity::class
            ))
            ->setParameters([
                'state' => ColonyFunctionManager::STATE_ENABLED,
                'commodityType' => CommodityTypeConstants::COMMODITY_TYPE_STANDARD,
                'userId' => $user->getId(),
            ])
            ->toIterable();
    }

    #[\Override]
    public function getProductionByCommodityAndUser(int $commodityId, User $user): int
    {
        return (int) $this->getEntityManager()->createQuery(sprintf(
            'SELECT %s
            FROM %s f
            JOIN f.colony col
            JOIN %s bc WITH bc.building = f.building
            WHERE col.user_id = :userId AND f.aktiv = :state AND bc.commodity_id = :commodityId',
            BuildingProductionSum::expression(),
            PlanetField::class,
            BuildingCommodity::class
        ))->setParameters([
            'state' => ColonyFunctionManager::STATE_ENABLED,
            'userId' => $user->getId(),
            'commodityId' => $commodityId
        ])->getSingleScalarResult();
    }

    #[\Override]
    public function canProduceCommodity(int $userId, int $commodityId): bool
    {
        $rsm = new ResultSetMapping();
        $rsm->addScalarResult('buildings_id', 'buildings_id', 'integer');

        $query = $this->getEntityManager()->createNativeQuery(
            'SELECT bc.buildings_id
            FROM stu_buildings_commodity bc
            JOIN stu_buildings b ON bc.buildings_id = b.id
            LEFT JOIN stu_researched r ON b.research_id = r.research_id AND r.user_id = :userId AND r.aktiv = 0
            WHERE bc.commodity_id = :commodityId
            AND bc.count > 0
            AND (b.research_id IS NULL OR r.id IS NOT NULL)',
            $rsm
        );

        $query->setParameters([
            'commodityId' => $commodityId,
            'userId' => $userId
        ]);

        $result = $query->getResult();

        return !empty($result);
    }
}
