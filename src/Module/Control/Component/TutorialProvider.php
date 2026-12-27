<?php

declare(strict_types=1);

namespace Stu\Module\Control\Component;

use Stu\Component\Game\JavascriptExecutionTypeEnum;
use Stu\Module\Control\Component\View\ViewControllerContext;
use Stu\Module\Control\GameController;
use Stu\Module\Control\ViewContextMetadataTypeEnum;
use Stu\Module\Game\View\Overview\Overview;
use Stu\Module\Game\View\ShowInnerContent\ShowInnerContent;
use Stu\Orm\Entity\TutorialStep;
use Stu\Orm\Repository\TutorialStepRepositoryInterface;
use Stu\Orm\Repository\UserTutorialRepositoryInterface;

class TutorialProvider
{
    public function __construct(
        private UserTutorialRepositoryInterface $userTutorialRepository,
        private TutorialStepRepositoryInterface $tutorialStepRepository
    ) {}

    public function setTemplateVariables(
        ViewControllerContext $context
    ): void {

        $user = $context->getUser();

        $userTutorials = $user->getTutorials();
        if ($userTutorials->isEmpty()) {
            return;
        }

        $module = $context->getModule();
        $view = $context->getViewIdentifier();
        if ($view === ShowInnerContent::VIEW_IDENTIFIER) {
            $module = $context->getViewContextMetadata(ViewContextMetadataTypeEnum::MODULE_VIEW);
            $view = Overview::VIEW_IDENTIFIER;
        } elseif ($view === GameController::DEFAULT_VIEW) {
            $view = Overview::VIEW_IDENTIFIER;
        }

        $userTutorial = $this->userTutorialRepository->findByUserAndView($user, $module, $view);
        if ($userTutorial === null) {
            return;
        }

        $tutorialSteps = $this->tutorialStepRepository->findByUserAndView($user, $module, $view);
        if ($tutorialSteps == []) {
            return;
        }

        $payloadArray = array_map(fn (TutorialStep $tutorialStep): array => $this->convertTutorialStep($tutorialStep), $tutorialSteps);

        $context->addExecuteJS(sprintf(
            "initTutorialSteps('%s', %d);",
            json_encode($payloadArray),
            $userTutorial->getTutorialStep()->getId()
        ), JavascriptExecutionTypeEnum::AFTER_RENDER);
    }

    /** @return array<string, mixed> */
    private function convertTutorialStep(TutorialStep $tutorialStep): array
    {
        $result = [];

        if ($tutorialStep->getElementIds() !== null) {
            $result['elementIds'] = array_map('trim', explode(',', $tutorialStep->getElementIds()));
        }

        if ($tutorialStep->getTitle() !== null) {
            $result['title'] = trim((string)json_encode($tutorialStep->getTitle()), '"');
        }

        if ($tutorialStep->getText() !== null) {
            $result['text'] = trim((string)json_encode($tutorialStep->getText()), '"');
        }

        if ($tutorialStep->getInnerUpdate() !== null) {
            $result['innerUpdate'] = $tutorialStep->getInnerUpdate();
        }

        if ($tutorialStep->getFallbackIndex() !== null) {
            $result['fallbackIndex'] = $tutorialStep->getFallbackIndex();
        }

        $result['previousid'] = $tutorialStep->getPreviousStepId();
        $result['nextid'] = $tutorialStep->getNextStepId();

        return $result;
    }
}
