<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\View\ShowColonyScan;

use request;
use Stu\Component\Quest\AwayMission\AwayMissionAccess;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Component\Spacecraft\System\Type\MatrixScannerShipSystem;
use Stu\Exception\SanityCheckException;
use Stu\Lib\Interaction\InteractionCheckerBuilderFactoryInterface;
use Stu\Module\Colony\Lib\ColonyLibFactoryInterface;
use Stu\Module\Control\Component\View\ViewControllerContext;
use Stu\Module\Control\ViewControllerInterface;
use Stu\Module\Spacecraft\Lib\ColonySurfaceScan;
use Stu\Module\Spacecraft\Lib\SpacecraftLoaderInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Module\Spacecraft\View\ShowAwayMission\ShowAwayMission;
use Stu\Orm\Entity\AwayMission;
use Stu\Orm\Entity\Colony;
use Stu\Orm\Entity\Ship;
use Stu\Orm\Entity\Spacecraft;
use Stu\Orm\Repository\AwayMissionRepositoryInterface;
use Stu\Orm\Repository\ColonyProtectionRepositoryInterface;

final class ShowColonyScan implements ViewControllerInterface
{
    public const string VIEW_IDENTIFIER = 'SHOW_COLONY_SCAN';

    /** @param SpacecraftLoaderInterface<SpacecraftWrapperInterface> $spacecraftLoader */
    public function __construct(
        private SpacecraftLoaderInterface $spacecraftLoader,
        private ColonyLibFactoryInterface $colonyLibFactory,
        private ColonySurfaceScan $surfaceScan,
        private InteractionCheckerBuilderFactoryInterface $interactionCheckerBuilderFactory,
        private AwayMissionRepositoryInterface $missionRepository,
        private AwayMissionAccess $missionAccess,
        private ShowAwayMission $showAwayMission,
        private ColonyProtectionRepositoryInterface $protectionRepository
    ) {}

    #[\Override]
    public function handle(ViewControllerContext $game): void
    {
        $game->setPageTitle(_('Kolonie scannen'));

        $userId = $game->getUser()->getId();

        $wrapper = $this->spacecraftLoader->getWrapperByIdAndUser(
            request::indInt('id'),
            $userId,
            false,
            false
        );
        $ship = $wrapper->get();

        if ($ship->isCloaked()) {
            return;
        }

        $starsystemMap = $ship->getStarsystemMap();
        if ($starsystemMap === null) {
            throw new SanityCheckException('ship is not in system');
        }

        $colony = $starsystemMap->getColony();
        if ($colony === null) {
            throw new SanityCheckException('ship is not over colony');
        }

        $mission = $this->missionAccess->getAvailableMission($ship);
        if ($mission === null && !$ship->isSystemHealthy(SpacecraftSystemTypeEnum::MATRIX_SCANNER)) {
            throw new SanityCheckException('matrix scanner is not healthy');
        }

        $epsSystem = $wrapper->getEpsSystemData();
        if ($epsSystem === null) {
            throw new SanityCheckException('ship has no eps system installed');
        }

        if (!$ship->hasEnoughCrew($game)) {
            $game->setMacroInAjaxWindow('');
            return;
        }

        if ($epsSystem->getEps() < MatrixScannerShipSystem::SCAN_EPS_COST) {
            $game->getInfo()->addInformation(sprintf(_('Aktion nicht möglich, ungenügend Energie vorhanden. Bedarf: %dE'), MatrixScannerShipSystem::SCAN_EPS_COST));
            $game->setMacroInAjaxWindow('');
            return;
        }

        if (!$this->interactionCheckerBuilderFactory
            ->createInteractionChecker()
            ->setSource($ship)
            ->setTarget($colony)
            ->setCheckTypes([])
            ->check($game->getInfo())) {
            $game->setMacroInAjaxWindow('');
            return;
        }

        $epsSystem->lowerEps(MatrixScannerShipSystem::SCAN_EPS_COST)->update();

        $this->showScanResult($colony, $ship, $mission, $game);
    }

    private function showScanResult(Colony $colony, Spacecraft $ship, ?AwayMission $mission, ViewControllerContext $game): void
    {
        $colonySurface = $this->colonyLibFactory->createColonySurface($colony, null, false);
        $colonySurface->updateSurface();
        $game->setTemplateVar('currentColony', $colony);
        $game->setTemplateVar('SHIP', $ship);
        $game->setTemplateVar('DEPOSITS', $colony->getColonyClass()->getColonyClassDeposits());
        $game->setTemplateVar('SURFACE', $colonySurface);

        $this->surfaceScan->record($ship, $colony);

        if ($ship instanceof Ship && $mission !== null) {
            $progress = $this->missionRepository->initializeProgress($mission, $game->getUser());
            $this->showAwayMission->render($mission, $progress, $ship, $game);
            return;
        }

        $game->setTemplateVar('COLONY_PROTECTED', $this->protectionRepository->isProtected($colony));
        $game->setMacroInAjaxWindow('html/ship/colonyscan.twig');
    }
}
