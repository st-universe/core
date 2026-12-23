<?php

declare(strict_types=1);

namespace Stu\Orm\Repository;

use Stu\Component\Colony\Commodity\ChristmasProductionBonus;

final class BuildingProductionSum
{
    public static function expression(): string
    {
        if (!ChristmasProductionBonus::isActive()) {
            return 'SUM(bc.count)';
        }

        $cases = [];
        foreach (ChristmasProductionBonus::COMMODITIES_BY_FACTOR as $factor => $commodities) {
            $cases[] = sprintf(
                'WHEN bc.commodity_id IN (%s) THEN bc.count * %d',
                implode(', ', $commodities),
                $factor
            );
        }

        return sprintf('SUM(CASE WHEN bc.count <= 0 THEN bc.count %s ELSE bc.count END)', implode(' ', $cases));
    }
}
