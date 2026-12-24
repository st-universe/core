<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft\System\Type;

use Override;
use Stu\Component\Spacecraft\SpacecraftStateEnum;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Module\Ship\Lib\ShipWrapperInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;

final class PlanetaryScannerShipSystem extends AbstractSpacecraftSystemType
{
    #[Override]
    public function getSystemType(): SpacecraftSystemTypeEnum
    {
        return SpacecraftSystemTypeEnum::PLANETARY_SCANNER;
    }

    #[Override]
    public function getEnergyUsageForActivation(): int
    {
        return 50;
    }

    #[Override]
    public function getEnergyConsumption(): int
    {
        return 0;
    }

    #[Override]
    public function checkActivationConditions(SpacecraftWrapperInterface $wrapper, string &$reason): bool
    {
        $ship = $wrapper->get();
        $reason = match (true) {
            !$wrapper instanceof ShipWrapperInterface || $ship->getStarsystemMap() === null => 'das Schiff sich außerhalb eines Systems befindet',
            $ship->isShielded() => 'die Schilde aktiviert sind',
            $ship->isCloaked() => 'die Tarnung aktiviert ist',
            !$ship->getNbs() || !$ship->getLss() => 'Nahbereichs- und Langstreckensensoren aktiv sein müssen',
            $ship->getState() !== SpacecraftStateEnum::NONE => 'das Schiff bereits beschäftigt ist',
            default => ''
        };

        return $reason === '';
    }

    #[Override]
    public function deactivate(SpacecraftWrapperInterface $wrapper): void
    {
        parent::deactivate($wrapper);
        if ($wrapper instanceof ShipWrapperInterface) {
            $wrapper->getPlanetaryScannerSystemData()?->clear();
            if ($wrapper->get()->getState() === SpacecraftStateEnum::PLANETARY_SCAN) {
                $wrapper->get()->getCondition()->setState(SpacecraftStateEnum::NONE);
            }
        }
    }

    #[Override]
    public function handleDestruction(SpacecraftWrapperInterface $wrapper): void
    {
        $this->deactivate($wrapper);
    }
}
