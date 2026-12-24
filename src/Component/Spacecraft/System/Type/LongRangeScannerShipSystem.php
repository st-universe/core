<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft\System\Type;

use Stu\Component\Realtime\SpacecraftMovementPublisherInterface;
use Stu\Component\Spacecraft\System\SpacecraftSystemManagerInterface;
use Stu\Component\Spacecraft\System\SpacecraftSystemModeEnum;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Module\Ship\Lib\AstroEntryLibInterface;
use Stu\Module\Ship\Lib\ShipWrapperInterface;
use Stu\Module\Spacecraft\Lib\Interaction\TrackerDeviceManagerInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;

final class LongRangeScannerShipSystem extends AbstractScannerShipSystem
{
    public function __construct(
        AstroEntryLibInterface $astroEntryLib,
        TrackerDeviceManagerInterface $trackerDeviceManager,
        private SpacecraftMovementPublisherInterface $spacecraftMovementPublisher
    ) {
        parent::__construct($astroEntryLib, $trackerDeviceManager);
    }

    #[\Override]
    public function getSystemType(): SpacecraftSystemTypeEnum
    {
        return SpacecraftSystemTypeEnum::LSS;
    }

    #[\Override]
    public function activate(SpacecraftWrapperInterface $wrapper, SpacecraftSystemManagerInterface $manager): void
    {
        parent::activate($wrapper, $manager);
        $this->spacecraftMovementPublisher->publishCoverageChanged($wrapper->get());
    }

    #[\Override]
    public function checkDeactivationConditions(SpacecraftWrapperInterface $wrapper, string &$reason): bool
    {
        $trackerData = $wrapper instanceof ShipWrapperInterface ? $wrapper->getTrackerSystemData() : null;

        //not possible if tracker active
        if ($trackerData !== null && $trackerData->targetId !== null) {
            $reason = _('der Tracker aktiv ist');
            return false;
        }

        return true;
    }

    #[\Override]
    public function deactivate(SpacecraftWrapperInterface $wrapper): void
    {
        $spacecraft = $wrapper->get();
        $spacecraft->getSpacecraftSystem($this->getSystemType())->setMode(SpacecraftSystemModeEnum::MODE_OFF);
        $this->spacecraftMovementPublisher->publishCoverageChanged($spacecraft);

        //other consequences
        $this->stopScans($wrapper, $spacecraft);
    }

    #[\Override]
    public function handleDamage(SpacecraftWrapperInterface $wrapper): void
    {
        $this->spacecraftMovementPublisher->publishCoverageChanged($wrapper->get());
    }

    #[\Override]
    public function handleDestruction(SpacecraftWrapperInterface $wrapper): void
    {
        $spacecraft = $wrapper->get();
        $this->spacecraftMovementPublisher->publishCoverageChanged($spacecraft);
        $this->stopScans($wrapper, $spacecraft);

        if ($wrapper instanceof ShipWrapperInterface) {
            $this->trackerDeviceManager->deactivateTrackerIfActive($wrapper, false);
        }
    }
}
