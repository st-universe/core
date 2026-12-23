<?php

declare(strict_types=1);

namespace Stu\Component\Colony\Commodity;

use DateTimeImmutable;
use Stu\StuTestCase;

final class ChristmasProductionBonusTest extends StuTestCase
{
    public function testAnnualWindowUsesBerlinTime(): void
    {
        foreach ([2025, 2026, 2027] as $year) {
            self::assertFalse(ChristmasProductionBonus::isActive(new DateTimeImmutable("$year-12-23 22:58:59 UTC")));
            self::assertTrue(ChristmasProductionBonus::isActive(new DateTimeImmutable("$year-12-23 22:59:00 UTC")));
            self::assertTrue(ChristmasProductionBonus::isActive(new DateTimeImmutable("$year-12-31 22:59:59 UTC")));
            self::assertFalse(ChristmasProductionBonus::isActive(new DateTimeImmutable("$year-12-31 23:00:00 UTC")));
        }
    }

    public function testOnlySelectedPositiveAmountsAreMultiplied(): void
    {
        $christmas = new DateTimeImmutable('2026-12-24');
        $january = new DateTimeImmutable('2027-01-01 12:00');
        $commodities = [
            5 => [2, 4, 21, 8, 7, 51, 1701, 1702, 1703, 1711, 1712, 1721, 1722, 1731],
            3 => [29, 32, 5, 6],
            2 => [31, 33, 34, 35, 36],
            1 => [1, 3, 19, 50, 1700],
        ];

        foreach ($commodities as $factor => $ids) {
            foreach ($ids as $id) {
                self::assertSame(7 * $factor, ChristmasProductionBonus::apply($id, 7, $christmas), "Waren-ID $id");
                self::assertSame(7, ChristmasProductionBonus::apply($id, 7, $january));
                self::assertSame(-7, ChristmasProductionBonus::apply($id, -7, $christmas));
                self::assertSame(0, ChristmasProductionBonus::apply($id, 0, $christmas));
            }
        }
    }
}
