<?php

declare(strict_types=1);

namespace Stu\Module\Tick\Process;

use Override;
use Stu\Component\Spacecraft\SpacecraftStateEnum;
use Stu\Component\Spacecraft\System\SpacecraftSystemModeEnum;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Module\Control\StuRandom;
use Stu\Module\Control\StuTime;
use Stu\Module\Message\Lib\PrivateMessageFolderTypeEnum;
use Stu\Module\Message\Lib\PrivateMessageSenderInterface;
use Stu\Module\PlayerSetting\Lib\UserConstants;
use Stu\Module\Ship\Lib\PlanetaryScanTarget;
use Stu\Module\Ship\Lib\ShipWrapperInterface;
use Stu\Module\Spacecraft\Lib\ColonySurfaceScan;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperFactoryInterface;
use Stu\Orm\Entity\Colony;
use Stu\Orm\Entity\Ship;
use Stu\Orm\Repository\ColonyRepositoryInterface;
use Stu\Orm\Repository\SpacecraftSystemRepositoryInterface;

final class FinishPlanetaryScans implements ProcessTickHandlerInterface
{
    public function __construct(
        private SpacecraftSystemRepositoryInterface $systems,
        private SpacecraftWrapperFactoryInterface $wrapperFactory,
        private ColonyRepositoryInterface $colonies,
        private PlanetaryScanTarget $target,
        private ColonySurfaceScan $surfaceScan,
        private PrivateMessageSenderInterface $privateMessageSender,
        private StuRandom $random,
        private StuTime $stuTime
    ) {}

    #[Override]
    public function work(): void
    {
        $now = $this->stuTime->time();
        $systems = $this->systems->findBy([
            'system_type' => SpacecraftSystemTypeEnum::PLANETARY_SCANNER,
            'mode' => SpacecraftSystemModeEnum::MODE_ON
        ]);
        foreach ($systems as $system) {
            $ship = $system->getSpacecraft();
            if (!$ship instanceof Ship) {
                continue;
            }

            $wrapper = $this->wrapperFactory->wrapShip($ship);
            $scanner = $wrapper->getPlanetaryScannerSystemData();
            $active = $this->isScanning($ship)
                && $scanner?->colonyId !== null
                && $scanner->finishTime !== null;
            if ($active && $scanner->finishTime > $now) {
                continue;
            }

            $colony = $active ? $this->colonies->find($scanner->colonyId) : null;
            $message = $this->finishScan($wrapper, $colony, $system->getStatus());

            $wrapper->getSpacecraftSystemManager()->deactivate($wrapper, SpacecraftSystemTypeEnum::PLANETARY_SCANNER, true);
            $this->privateMessageSender->send(
                UserConstants::USER_NOONE,
                $ship->getUser()->getId(),
                $message,
                PrivateMessageFolderTypeEnum::SPECIAL_SHIP,
                $ship
            );
        }
    }

    private function finishScan(ShipWrapperInterface $wrapper, ?Colony $colony, int $scannerStatus): string
    {
        $ship = $wrapper->get();
        if ($colony === null || !$this->target->isAvailable($wrapper, $colony)) {
            return sprintf('Der Oberflächenscan der %s wurde abgebrochen', $ship->getName());
        }

        if ($this->random->rand(1, 100) > $scannerStatus) {
            return sprintf('Der Oberflächenscan von %s durch die %s ist fehlgeschlagen', $colony->getName(), $ship->getName());
        }

        $this->surfaceScan->record($ship, $colony);
        return sprintf('Die %s hat den Oberflächenscan von %s abgeschlossen. Die Oberfläche wurde in der Datenbank gespeichert', $ship->getName(), $colony->getName());
    }

    private function isScanning(Ship $ship): bool
    {
        return $ship->getState() === SpacecraftStateEnum::PLANETARY_SCAN
            && $ship->isSystemHealthy(SpacecraftSystemTypeEnum::PLANETARY_SCANNER)
            && !$ship->isShielded()
            && !$ship->isCloaked()
            && $ship->getNbs()
            && $ship->getLss();
    }
}
