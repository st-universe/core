<?php

declare(strict_types=1);

namespace Stu\Module\Ship\Action\StartPlanetaryScan;

use Override;
use request;
use Stu\Component\Game\TimeConstants;
use Stu\Component\Spacecraft\SpacecraftStateEnum;
use Stu\Component\Spacecraft\System\Control\ActivatorDeactivatorHelperInterface;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Module\Control\ActionControllerInterface;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Control\StuTime;
use Stu\Module\Ship\Lib\PlanetaryScanTarget;
use Stu\Module\Ship\Lib\ShipLoaderInterface;
use Stu\Module\Spacecraft\View\ShowSpacecraft\ShowSpacecraft;
use Stu\Orm\Repository\ColonyRepositoryInterface;

final class StartPlanetaryScan implements ActionControllerInterface
{
    public const string ACTION_IDENTIFIER = 'B_START_PLANETARY_SCAN';

    public function __construct(
        private ShipLoaderInterface $shipLoader,
        private ColonyRepositoryInterface $colonyRepository,
        private PlanetaryScanTarget $target,
        private ActivatorDeactivatorHelperInterface $helper,
        private StuTime $stuTime
    ) {}

    #[Override]
    public function handle(ActionControllerContext $context): void
    {
        $context->setView(ShowSpacecraft::VIEW_IDENTIFIER);
        $wrapper = $this->shipLoader->getWrapperByIdAndUser(request::postIntFatal('id'), $context->getUser()->getId());
        $ship = $wrapper->get();
        $scanner = $wrapper->getPlanetaryScannerSystemData();
        $colony = $this->colonyRepository->find(request::postIntFatal('colonyid'));
        if ($scanner === null || $colony === null || !$this->target->isAvailable($wrapper, $colony)) {
            $context->getInfo()->addInformation('Diese Kolonie kann von hier aus nicht gescannt werden');
            return;
        }

        if (!$this->helper->activate($wrapper, SpacecraftSystemTypeEnum::PLANETARY_SCANNER, $context->getInfo())) {
            return;
        }

        $finishTime = $this->stuTime->time() + TimeConstants::ONE_DAY_IN_SECONDS;
        $scanner->start($colony->getId(), $finishTime);
        $ship->getCondition()->setState(SpacecraftStateEnum::PLANETARY_SCAN);
        $context->getInfo()->addInformationf(
            'Der Oberflächenscan von %s läuft bis %s',
            $colony->getName(),
            $this->stuTime->transformToStuDateTime($finishTime)
        );
    }

    #[Override]
    public function performSessionCheck(): bool
    {
        return true;
    }
}
