<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft\Event;

use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Orm\Entity\Spacecraft;

final readonly class SpacecraftShotEvent
{
    public function __construct(
        public Spacecraft $source,
        public Spacecraft $target,
        public SpacecraftSystemTypeEnum $weapon,
        public bool $hit,
        public bool $shieldDamage,
        public bool $hullDamage
    ) {}
}
