<?php

declare(strict_types=1);

namespace Stu\Config;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stu\Component\Game\ModuleEnum;
use Stu\Module\Control\GameControllerInterface;
use Throwable;

final class GameRequestTransaction
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GameRequestRunnerInterface $requestRunner,
        private readonly GameControllerInterface $game,
        private readonly LoggerInterface $logger
    ) {}

    public function run(ModuleEnum $module): void
    {
        $bufferLevel = ob_get_level();
        try {
            $this->entityManager->wrapInTransaction(fn () => $this->requestRunner->run($module));
        } catch (Throwable $error) {
            while (ob_get_level() > $bufferLevel) {
                if (!ob_end_clean()) {
                    break;
                }
            }
            if (!$this->game->getGameData()->combatCommitted) {
                throw $error;
            }

            $this->entityManager->getConnection()->close();
            $this->handleCombatDisplayFailure($error);
            return;
        }

        echo $this->game->getGameData()->pendingCombatHtml ?? '';
    }

    private function handleCombatDisplayFailure(Throwable $error): void
    {
        $requestId = $this->game->getGameRequest()->getRequestId();
        try {
            $this->logger->error('Response failed after combat commit', ['request_id' => $requestId, 'exception' => $error]);
        } catch (Throwable) {
            error_log(sprintf('Response failed after combat commit (request %s)', $requestId));
        }

        if (!headers_sent()) {
            header_remove('Location');
            header('Cache-Control: no-store');
            http_response_code(204);
        }
    }
}
