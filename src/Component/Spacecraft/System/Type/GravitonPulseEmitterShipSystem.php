<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft\System\Type;

use Override;
use Stu\Component\Game\TimeConstants;
use Stu\Component\Spacecraft\System\SpacecraftSystemManagerInterface;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Orm\Entity\Spacecraft;

final class GravitonPulseEmitterShipSystem extends AbstractSpacecraftSystemType
{
    #[Override]
    public function getSystemType(): SpacecraftSystemTypeEnum
    {
        return SpacecraftSystemTypeEnum::GRAVITON_PULSE_EMITTER;
    }

    #[Override]
    public function getEnergyUsageForActivation(): int
    {
        return 40;
    }

    #[Override]
    public function getEnergyConsumption(): int
    {
        return 0;
    }

    #[Override]
    public function getCooldownSeconds(): int
    {
        return TimeConstants::ONE_HOUR_IN_SECONDS;
    }

    #[Override]
    public function activate(SpacecraftWrapperInterface $wrapper, SpacecraftSystemManagerInterface $manager): void {}

    #[Override]
    public function checkActivationConditions(SpacecraftWrapperInterface $wrapper, string &$reason): bool
    {
        $ship = $wrapper->get();
        $reason = match (true) {
            $ship->getWarpDriveState() => 'der Warpantrieb aktiviert ist',
            $ship->isShielded() => 'die Schilde aktiviert sind',
            !$ship->isSystemHealthy(SpacecraftSystemTypeEnum::DEFLECTOR) => 'der Deflektor nicht funktionsfähig ist',
            default => ''
        };

        return $reason === '';
    }

    public static function canDisrupt(Spacecraft $source, Spacecraft $holder): bool
    {
        $held = $holder->getTractoredShip();

        return $held !== null
            && $holder !== $source
            && $holder->getLocation() === $source->getLocation()
            && $held->getLocation() === $source->getLocation()
            && $holder->getSystemState(SpacecraftSystemTypeEnum::TRACTOR_BEAM)
            && self::isVisibleAndAvailable($holder)
            && self::isVisibleAndAvailable($held);
    }

    private static function isVisibleAndAvailable(Spacecraft $ship): bool
    {
        return !$ship->isCloaked() && !$ship->isRpgModuleInvisible() && !$ship->getUser()->isVacationRequestOldEnough();
    }
}
