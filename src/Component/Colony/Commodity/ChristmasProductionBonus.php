<?php

declare(strict_types=1);

namespace Stu\Component\Colony\Commodity;

use DateTimeImmutable;
use DateTimeZone;
use Stu\Module\Commodity\CommodityTypeConstants;

final class ChristmasProductionBonus
{
    public const array COMMODITIES_BY_FACTOR = [
        5 => [
            CommodityTypeConstants::COMMODITY_BUILDING_MATERIALS,
            CommodityTypeConstants::COMMODITY_TRANSPARENT_ALUMINIUM,
            CommodityTypeConstants::COMMODITY_DURANIUM,
            CommodityTypeConstants::COMMODITY_DILITHIUM,
            CommodityTypeConstants::COMMODITY_PLASMA,
            CommodityTypeConstants::COMMODITY_RESEARCH_LVL1,
            CommodityTypeConstants::COMMODITY_RESEARCH_LVL2,
            CommodityTypeConstants::COMMODITY_RESEARCH_LVL3,
            ...CommodityTypeConstants::COMMODITY_RESEARCH_LVL4,
            CommodityTypeConstants::COMMODITY_LIQUID_LATINUM,
        ],
        2 => [
            CommodityTypeConstants::COMMODITY_ISOLINEAR_STORAGE_CHIP,
            CommodityTypeConstants::COMMODITY_NITRIUM_CIRCUITS,
            CommodityTypeConstants::COMMODITY_SUBSPACE_FIELD_COILS,
            CommodityTypeConstants::COMMODITY_METAPHASE_CONVERTER,
            CommodityTypeConstants::COMMODITY_MIKRODYNE_MODULATOR,
        ],
        3 => [
            CommodityTypeConstants::COMMODITY_TRITANIUM,
            CommodityTypeConstants::COMMODITY_HIGH_ENERGY_PLASMA,
            CommodityTypeConstants::COMMODITY_DEUTERIUM,
            CommodityTypeConstants::COMMODITY_ANTIMATTER,
        ],
    ];

    public static function isActive(?DateTimeImmutable $now = null): bool
    {
        $now ??= DateTimeImmutable::createFromTimestamp($_SERVER['REQUEST_TIME'] ?? time());
        $localTime = $now->setTimezone(new DateTimeZone('Europe/Berlin'));

        return $localTime->format('m-d H:i') >= '12-23 23:59';
    }

    public static function apply(int $commodityId, int $amount, ?DateTimeImmutable $now = null): int
    {
        if ($amount <= 0 || !self::isActive($now)) {
            return $amount;
        }

        foreach (self::COMMODITIES_BY_FACTOR as $factor => $commodities) {
            if (in_array($commodityId, $commodities, true)) {
                return $amount * $factor;
            }
        }

        return $amount;
    }
}
