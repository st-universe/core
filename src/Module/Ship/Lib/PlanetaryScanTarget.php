<?php

declare(strict_types=1);

namespace Stu\Module\Ship\Lib;

use Stu\Extension\ExtensionHooks;
use Stu\Orm\Entity\Colony;

final class PlanetaryScanTarget
{
    public function __construct(private ExtensionHooks $extensions) {}

    public function getRange(ShipWrapperInterface $wrapper): int
    {
        return (int) ceil(($wrapper->getLssSystemData()?->getSensorRange() ?? 0) / 2);
    }

    public function isAvailable(ShipWrapperInterface $wrapper, Colony $colony): bool
    {
        $ship = $wrapper->get();
        $origin = $ship->getStarsystemMap();
        $target = $colony->getStarsystemMap();

        return $origin !== null
            && $origin->getSystemId() === $target->getSystemId()
            && max(abs($origin->getSx() - $target->getSx()), abs($origin->getSy() - $target->getSy())) <= $this->getRange($wrapper)
            && $colony->getUserId() !== $ship->getUser()->getId()
            && !$colony->getUser()->isVacationRequestOldEnough()
            && $this->extensions->interaction($ship, $colony) === null;
    }
}
