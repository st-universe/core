<?php

declare(strict_types=1);

namespace Stu\Module\Ship\Lib;

use Stu\Component\Spacecraft\System\Data\AstroLaboratorySystemData;
use Stu\Component\Spacecraft\System\Data\BussardCollectorSystemData;
use Stu\Component\Spacecraft\System\Data\PlanetaryScannerSystemData;
use Stu\Component\Spacecraft\System\Data\TrackerSystemData;
use Stu\Component\Spacecraft\System\Data\WebEmitterSystemData;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Module\Station\Lib\StationWrapperInterface;
use Stu\Orm\Entity\Ship;

interface ShipWrapperInterface extends SpacecraftWrapperInterface
{
    #[\Override]
    public function get(): Ship;

    public function canLandOnCurrentColony(): bool;

    public function canBeRetrofitted(): bool;

    public function getTractoringSpacecraftWrapper(): ?SpacecraftWrapperInterface;

    public function getDockedToStationWrapper(): ?StationWrapperInterface;

    public function getBussardCollectorSystemData(): ?BussardCollectorSystemData;

    public function getTrackerSystemData(): ?TrackerSystemData;

    public function getWebEmitterSystemData(): ?WebEmitterSystemData;

    public function getAstroLaboratorySystemData(): ?AstroLaboratorySystemData;

    public function getPlanetaryScannerSystemData(): ?PlanetaryScannerSystemData;
}
