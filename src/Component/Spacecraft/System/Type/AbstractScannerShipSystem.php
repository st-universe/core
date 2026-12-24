<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft\System\Type;

use Stu\Component\Spacecraft\SpacecraftStateEnum;
use Stu\Component\Spacecraft\System\SpacecraftSystemModeEnum;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Module\Ship\Lib\AstroEntryLibInterface;
use Stu\Module\Spacecraft\Lib\Interaction\TrackerDeviceManagerInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Orm\Entity\Spacecraft;

abstract class AbstractScannerShipSystem extends AbstractSpacecraftSystemType
{
    public function __construct(
        private AstroEntryLibInterface $astroEntryLib,
        protected TrackerDeviceManagerInterface $trackerDeviceManager
    ) {}

    protected function stopScans(SpacecraftWrapperInterface $wrapper, Spacecraft $spacecraft): void
    {
        $state = $spacecraft->getState();
        if ($state === SpacecraftStateEnum::PLANETARY_SCAN) {
            $wrapper->getSpacecraftSystemManager()->deactivate($wrapper, SpacecraftSystemTypeEnum::PLANETARY_SCANNER, true);
        }
        if ($spacecraft->hasSpacecraftSystem(SpacecraftSystemTypeEnum::ASTRO_LABORATORY)) {
            $spacecraft->getSpacecraftSystem(SpacecraftSystemTypeEnum::ASTRO_LABORATORY)->setMode(SpacecraftSystemModeEnum::MODE_OFF);

            if ($state === SpacecraftStateEnum::ASTRO_FINALIZING) {
                $this->astroEntryLib->cancelAstroFinalizing($wrapper);
            }
        }
    }
}
