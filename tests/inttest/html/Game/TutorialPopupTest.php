<?php

declare(strict_types=1);

namespace Stu\Html\Game;

use Doctrine\ORM\EntityManagerInterface;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use request;
use Stu\Component\Game\ModuleEnum;
use Stu\Module\Control\GameControllerInterface;
use Stu\Module\Control\StuTime;
use Stu\Module\Game\Action\SwitchView\SwitchView;
use Stu\Module\Game\View\Overview\Overview;
use Stu\Orm\Entity\GameRequest;
use Stu\Orm\Entity\TutorialStep;
use Stu\Orm\Repository\UserTutorialRepositoryInterface;
use Stu\StubGameComponentsTrait;
use Stu\TwigTestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TutorialPopupTest extends TwigTestCase
{
    use StubGameComponentsTrait;

    #[TestWith([ModuleEnum::RESEARCH, []])]
    #[TestWith([ModuleEnum::GAME, [SwitchView::ACTION_IDENTIFIER => 1, 'view' => 'research', 'switch' => 1]])]
    public function testResearchOverviewStartsTheUsersTutorial(ModuleEnum $module, array $parameters): void
    {
        $this->stubGameComponents();
        $container = $this->getContainer();
        $time = $container->get(StuTime::class);
        self::assertInstanceOf(MockInterface::class, $time);
        $time->shouldReceive('hrtime')->andReturn(1);
        $game = $container->get(GameControllerInterface::class);
        $em = $container->get(EntityManagerInterface::class);
        $step = new TutorialStep();
        $step->setModule(ModuleEnum::RESEARCH);
        $em->getClassMetadata(TutorialStep::class)->setFieldValue($step, 'view', Overview::VIEW_IDENTIFIER);
        $step->setElementIds('researchlist');
        $step->setTitle('Forschungstutorial');
        $step->setText('Wähle eine Forschung');
        $em->persist($step);
        $em->flush();
        $tutorials = $container->get(UserTutorialRepositoryInterface::class);
        $tutorials->save($tutorials->prototype()->setUser($game->getUser())->setTutorialStep($step));

        request::setMockVars($parameters);
        ob_start();
        try {
            $game->main($module, new GameRequest());
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertStringContainsString('id="researchlist"', $html);
        self::assertSame(1, substr_count($html, 'initTutorialSteps('));
        self::assertStringContainsString('Forschungstutorial', $html);
    }
}
