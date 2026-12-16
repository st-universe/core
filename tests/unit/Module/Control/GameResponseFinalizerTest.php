<?php

declare(strict_types=1);

namespace Stu\Module\Control;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Stu\Module\Control\Render\GameTwigRendererInterface;
use Stu\Module\Twig\TwigPageInterface;
use Stu\Orm\Entity\GameRequest;
use Stu\StuTestCase;

class GameResponseFinalizerTest extends StuTestCase
{
    public static function transactionStates(): iterable
    {
        yield 'ordinary request' => [false, null, false];
        yield 'Borg attack in a top-level transaction' => [true, 1, true];
        yield 'Borg attack inside a savepoint' => [true, 2, false];
        yield 'Borg attack without a transaction' => [true, 0, false];
    }

    #[DataProvider('transactionStates')]
    public function testFinalizeRendersAfterTheRequestedTransactionBoundary(bool $commitBeforeRendering, ?int $nestingLevel, bool $expectCommit): void
    {
        $twigPage = $this->mock(TwigPageInterface::class);
        $componentSetup = $this->mock(ComponentSetupInterface::class);
        $renderer = $this->mock(GameTwigRendererInterface::class);
        $game = $this->mock(GameControllerInterface::class);
        $gameRequest = $this->mock(GameRequest::class);
        $entityManager = $this->mock(EntityManagerInterface::class);

        $gameData = new GameData();
        $gameData->commitBeforeRendering = $commitBeforeRendering;
        $game->shouldReceive('getGameData')->once()->andReturn($gameData);
        if ($nestingLevel === null) {
            $entityManager->shouldNotReceive('getConnection');
        } else {
            $connection = $this->mock(Connection::class);
            $entityManager->shouldReceive('getConnection')->once()->andReturn($connection);
            $connection->shouldReceive('getTransactionNestingLevel')->once()->andReturn($nestingLevel);
        }
        if ($expectCommit) {
            $entityManager->shouldReceive('flush')->once()->globally()->ordered();
            $entityManager->shouldReceive('commit')->once()->globally()->ordered();
            $entityManager->shouldReceive('beginTransaction')->once()->globally()->ordered();
        } else {
            $entityManager->shouldNotReceive('flush', 'commit', 'beginTransaction');
        }

        $twigPage->shouldReceive('isTemplateSet')->once()->andReturnTrue();
        $componentSetup->shouldReceive('setup')->withNoArgs()->once()->globally()->ordered();
        $game->shouldReceive('hasUser')->once()->andReturnFalse();
        $renderer->shouldReceive('render')
            ->with($game, null)
            ->once()
            ->andReturn('rendered response');
        $gameRequest->shouldReceive('setRenderMs')
            ->with(Mockery::type('int'))
            ->once();

        $result = new GameResponseFinalizer($twigPage, $componentSetup, $renderer, $entityManager)
            ->finalize($game, $gameRequest);

        $this->assertSame('rendered response', $result);
        $this->assertSame($expectCommit, $gameData->combatCommitted);
    }
}
