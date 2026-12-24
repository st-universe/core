<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft\System\Data;

use Override;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;

final class PlanetaryScannerSystemData extends AbstractSystemData
{
    public ?int $colonyId = null;
    public ?int $finishTime = null;

    #[Override]
    public function getSystemType(): SpacecraftSystemTypeEnum
    {
        return SpacecraftSystemTypeEnum::PLANETARY_SCANNER;
    }

    public function start(int $colonyId, int $finishTime): void
    {
        $this->colonyId = $colonyId;
        $this->finishTime = $finishTime;
        $this->update();
    }

    public function clear(): void
    {
        $this->colonyId = null;
        $this->finishTime = null;
        $this->update();
    }
}
