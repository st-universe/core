<?php

declare(strict_types=1);

namespace Stu\Module\Control;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use request;
use Stu\Module\Control\Render\GameTwigRendererInterface;
use Stu\Module\Logging\StuLogger;
use Stu\Module\Twig\TwigPageInterface;
use Stu\Orm\Entity\GameRequest;

final class GameResponseFinalizer implements GameResponseFinalizerInterface
{
    public function __construct(
        private readonly TwigPageInterface $twigPage,
        private readonly ComponentSetupInterface $componentSetup,
        private readonly GameTwigRendererInterface $gameTwigRenderer,
        private readonly EntityManagerInterface $entityManager
    ) {}

    #[Override]
    public function finalize(GameControllerInterface $game, GameRequest $gameRequest): string
    {
        $gameData = $game->getGameData();
        if ($gameData->commitBeforeRendering && $this->entityManager->getConnection()->getTransactionNestingLevel() === 1) {
            $this->entityManager->flush();
            $this->entityManager->commit();
            $gameData->combatCommitted = true;
            $this->entityManager->beginTransaction();
        }

        if (!$this->twigPage->isTemplateSet()) {
            StuLogger::logf('NO TEMPLATE FILE SPECIFIED, Method: %s', request::isPost() ? 'POST' : 'GET');
            StuLogger::log(print_r(request::isPost() ? request::postvars() : request::getvars(), true));
        }

        $this->componentSetup->setup();

        $user = $game->hasUser() ? $game->getUser() : null;
        $startTime = hrtime(true);
        $renderResult = $this->gameTwigRenderer->render($game, $user);
        $renderMs = hrtime(true) - $startTime;

        $gameRequest->setRenderMs((int)ceil($renderMs / 1_000_000));

        return $renderResult;
    }
}
