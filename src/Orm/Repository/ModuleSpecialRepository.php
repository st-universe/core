<?php

declare(strict_types=1);

namespace Stu\Orm\Repository;

use Doctrine\ORM\EntityRepository;
use Stu\Orm\Entity\ModuleSpecial;

/**
 * @extends EntityRepository<ModuleSpecial>
 */
final class ModuleSpecialRepository extends EntityRepository implements ModuleSpecialRepositoryInterface
{
    #[\Override]
    public function getModuleIdsBySpecialId(): array
    {
        $rows = $this->createQueryBuilder('ms')
            ->select('DISTINCT ms.special_id AS specialId, ms.module_id AS moduleId')
            ->orderBy('ms.special_id', 'ASC')
            ->addOrderBy('ms.module_id', 'ASC')
            ->getQuery()
            ->getScalarResult();

        $moduleIds = [];
        foreach ($rows as $row) {
            $moduleIds[(int) $row['specialId']][] = (int) $row['moduleId'];
        }

        return $moduleIds;
    }

    #[\Override]
    public function getByModule(int $moduleId): array
    {
        return $this->findBy([
            'module_id' => $moduleId
        ]);
    }
}
