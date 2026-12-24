<?php

declare(strict_types=1);

namespace Stu\Action;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use request;
use Stu\ActionTestCase;
use Stu\Component\Spacecraft\SpacecraftStateEnum;
use Stu\Component\Spacecraft\System\SpacecraftSystemModeEnum as Mode;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum as SystemType;
use Stu\Lib\Information\InformationWrapper;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Control\Component\View\ViewControllerContext;
use Stu\Module\Control\StuRandom;
use Stu\Module\Control\StuTime;
use Stu\Module\Ship\Action\EmitGravitonPulse\EmitGravitonPulse;
use Stu\Module\Ship\Action\StartPlanetaryScan\StartPlanetaryScan;
use Stu\Module\Ship\Lib\PlanetaryScanTarget;
use Stu\Module\Spacecraft\Lib\Message\MessageCollection;
use Stu\Module\Spacecraft\Lib\Movement\Component\Consequence\Flight\AstroMappingConsequence;
use Stu\Module\Spacecraft\Lib\Movement\Route\FlightRouteInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperFactoryInterface;
use Stu\Module\Spacecraft\View\ShowSystemSettings\PlanetaryScannerSystemSettings;
use Stu\Module\Spacecraft\View\ShowSystemSettings\ShowSystemSettings;
use Stu\Module\Tick\Process\FinishPlanetaryScans;
use Stu\Module\Twig\TwigHelper;
use Stu\Orm\Entity\Colony;
use Stu\Orm\Entity\ColonyScan;
use Stu\Orm\Entity\PrivateMessage;
use Stu\Orm\Entity\Ship;
use Stu\Orm\Entity\SpacecraftSystem;
use Stu\Orm\Entity\StarSystemMap;
use Stu\Orm\Entity\User;
use Stu\Orm\Repository\StarSystemMapRepositoryInterface;
use Twig\Environment;

final class SpecialShipModulesIntegrationTest extends ActionTestCase
{
    private EntityManagerInterface $em;
    private Ship $ship;
    private ActionControllerContext $context;
    private InformationWrapper $info;

    #[Override]
    public function setUp(): void
    {
        parent::setUp();
        self::$testSession->setUserById(101);
        $this->em = $this->getContainer()->get(EntityManagerInterface::class);
        $this->ship = $this->em->find(Ship::class, 42);
        $this->info = new InformationWrapper();
        $this->context = $this->mock(ActionControllerContext::class);
        $this->context->shouldReceive('getUser')->andReturn($this->ship->getUser());
        $this->context->shouldReceive('getInfo')->andReturn($this->info);
        $this->context->shouldReceive('setView');
    }

    private function install(Ship $ship, SystemType $type, Mode $mode = Mode::MODE_OFF): SpacecraftSystem
    {
        $system = $ship->getSystems()->get($type->value);
        if ($system === null) {
            $system = new SpacecraftSystem()->setSpacecraft($ship)->setSystemType($type);
            $ship->getSystems()->set($type->value, $system);
            $this->em->persist($system);
        }
        return $system->setMode($mode)->setStatus(100);
    }

    private function popupEnvironment(): Environment
    {
        $container = $this->getContainer();
        $twig = new Environment($container->get(Environment::class)->getLoader(), ['cache' => false]);
        $container->make(TwigHelper::class, ['environment' => $twig])->registerFiltersAndFunctions();
        return $twig;
    }

    public function testShipControlsOnlyOfferHealthyModules(): void
    {
        $container = $this->getContainer();
        $twig = $this->popupEnvironment();
        $template = $twig->createTemplate("{% from 'html/spacecraft/control/control_mid.twig' import control_mid %}{{ control_mid(wrapper, null, null, false, null, null, false, null, 0, null, false, false) }}");
        $vars = ['wrapper' => $container->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship)];
        $emitter = $this->install($this->ship, SystemType::GRAVITON_PULSE_EMITTER);
        $scanner = $this->install($this->ship, SystemType::PLANETARY_SCANNER);
        $html = $template->render($vars);
        self::assertStringContainsString("showSystemSettingsWindow(this, 'GRAVITON_PULSE_EMITTER')", $html);
        self::assertStringContainsString("showSystemSettingsWindow(this, 'PLANETARY_SCANNER')", $html);
        self::assertStringContainsString('/assets/buttons/gpulse1.png', $html);
        self::assertStringContainsString('/assets/buttons/planetscan1.png', $html);
        $emitter->setStatus(0);
        $scanner->setStatus(0);
        $html = $template->render($vars);
        self::assertStringNotContainsString('GRAVITON_PULSE_EMITTER', $html);
        self::assertStringNotContainsString('PLANETARY_SCANNER', $html);
    }

    public function testPulsePopupFormatsBothShipNamesAndKeepsIdsHidden(): void
    {
        $holder = $this->prepareBeam();
        $holder->setName('[b]Födi Aerie[/b]');
        $holder->getTractoredShip()->setName('[color=#6bd3ff]Aerie Zwo[/color]');
        $html = $this->popupEnvironment()->render('html/ship/gravitonPulseEmitter.twig', [
            'WRAPPER' => $this->getContainer()->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship),
            'HOLDERS' => [$holder]
        ]);
        self::assertStringContainsString('<strong>Födi Aerie</strong>', $html);
        self::assertStringContainsString('<span style="color: #6bd3ff">Aerie Zwo</span>', $html);
        self::assertStringContainsString('name="target" value="79"', $html);
        self::assertStringContainsString('name="held" value="77"', $html);
        self::assertStringNotContainsString('(79)', $html);
        self::assertStringNotContainsString('(77)', $html);
        self::assertStringContainsString('value="Gravitonimpuls emittieren"', $html);
        self::assertStringNotContainsString('Aktion', $html);
    }

    public function testScanPopupShowsColonyAndPosition(): void
    {
        $colony = $this->prepareScanner();
        $container = $this->getContainer();
        $wrapper = $container->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship);
        $vars = ['WRAPPER' => $wrapper];
        $view = $this->mock(ViewControllerContext::class);
        $view->shouldReceive('setMacroInAjaxWindow')->once()->with('html/ship/planetaryScanner.twig');
        $view->shouldReceive('setTemplateVar')->andReturnUsing(function (string $key, mixed $value) use (&$vars): void {
            $vars[$key] = $value;
        });
        $container->get(PlanetaryScannerSystemSettings::class)->setTemplateVariables(SystemType::PLANETARY_SCANNER, $wrapper, $view);
        self::assertSame([76759, 76760, 76764, 76765, 76770, 76771, 42], array_keys($vars['COLONIES']));
        $html = $this->popupEnvironment()->render('html/ship/planetaryScanner.twig', $vars);
        self::assertStringContainsString($colony->getName(), html_entity_decode($html));
        self::assertStringContainsString('7|11', $html);
        self::assertStringContainsString('value="Oberflächenscan starten"', $html);
        self::assertStringNotContainsString('Aktion', $html);
    }

    private function assertShipMessage(SystemType $type, string $expected): void
    {
        $view = $this->mock(ViewControllerContext::class);
        $view->shouldReceive('getUser')->andReturn($this->ship->getUser());
        $view->shouldReceive('getInfo')->andReturn($this->info);
        $view->shouldReceive('setPageTitle')->with($type->getDescription());
        $view->shouldReceive('setTemplateVar')->with('WRAPPER', self::anything());
        $view->shouldReceive('showMacro')->once()->with('html/systeminformation.twig');
        $view->shouldNotReceive('setMacroInAjaxWindow');
        request::setMockVars(['id' => 42, 'system' => $type->name]);
        $this->getContainer()->get(ShowSystemSettings::class)->handle($view);

        self::assertCount(1, $this->info->getInformations());
        self::assertStringContainsString($expected, $this->info->getInformationsAsString());
    }

    public static function moduleActivationCosts(): array
    {
        return [[SystemType::GRAVITON_PULSE_EMITTER, 40], [SystemType::PLANETARY_SCANNER, 50]];
    }

    #[DataProvider('moduleActivationCosts')]
    public function testEnergyWarningUsesStandardShipMessage(SystemType $type, int $cost): void
    {
        $this->install($this->ship, $type);
        $wrapper = $this->getContainer()->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship);
        $wrapper->getEpsSystemData()->setEps($cost - 1)->update();
        $this->assertShipMessage($type, sprintf('Energiemangels (%d benötigt)', $cost));
        self::assertStringStartsWith($this->ship->getName() . ': ', $this->info->getInformationsAsString());
        self::assertSame($cost - 1, $this->eps());
    }

    public function testMissingTractorBeamsReportedOnShipPage(): void
    {
        $this->prepareBeam()->setTractoredShip(null);
        $this->assertShipMessage(SystemType::GRAVITON_PULSE_EMITTER, 'Keine störbaren Traktorstrahlen');
        self::assertSame(107, $this->eps());
    }

    public function testMissingColoniesReportedOnShipPage(): void
    {
        $this->prepareScanner();
        $this->ship->setLocation($this->em->find(StarSystemMap::class, 204133));
        $this->assertShipMessage(SystemType::PLANETARY_SCANNER, 'Keine scanbaren Kolonien in Reichweite');
        self::assertSame(107, $this->eps());
    }

    private function prepareBeam(): Ship
    {
        $holder = $this->em->find(Ship::class, 79);
        $held = $this->em->find(Ship::class, 77);
        $this->ship->setLocation($holder->getLocation());
        $this->install($this->ship, SystemType::GRAVITON_PULSE_EMITTER);
        $this->install($holder, SystemType::TRACTOR_BEAM, Mode::MODE_ON);
        $this->install($holder, SystemType::DEFLECTOR);
        $holder->setTractoredShip($held);
        $this->em->flush();
        request::setMockVars(['id' => 42, 'target' => 79, 'held' => 77]);
        return $holder;
    }

    public static function pulseRolls(): array
    {
        return [
            [100, 1, 30, false],
            [100, 7500, 31, false],
            [100, 7501, null, false],
            [100, 8500, null, false],
            [100, 8501, null, true],
            [100, 10000, null, true],
            [50, 3750, 30, false],
            [50, 3751, null, false],
            [50, 4750, null, false],
            [50, 4751, null, true],
            [1, 75, 31, false],
            [1, 76, null, false],
            [1, 1075, null, false],
            [1, 1076, null, true],
        ];
    }

    #[DataProvider('pulseRolls')]
    public function testPulseOutcomes(int $status, int $roll, ?int $targetDamageRoll, bool $selfDamage): void
    {
        $holder = $this->prepareBeam();
        $emitter = $this->ship->getSpacecraftSystem(SystemType::GRAVITON_PULSE_EMITTER);
        $emitter->setStatus($status);
        $random = $this->mock(StuRandom::class);
        $random->shouldReceive('rand')->with(1, 10000)->once()->andReturn($roll);
        $success = $targetDamageRoll !== null;
        $random->shouldReceive('rand')->with(1, 100)->times($success ? 1 : 0)->andReturn($targetDamageRoll);
        $targetDamage = $success && $targetDamageRoll <= 30;
        $random->shouldReceive('rand')->with(5, 30)->times($targetDamage || $selfDamage ? 3 : 0)->andReturn(5, 17, 30);
        $before = time();
        $action = $this->getContainer()->make(EmitGravitonPulse::class, ['random' => $random]);
        $this->em->wrapInTransaction(fn () => $action->handle($this->context));

        self::assertSame(!$success, $holder->isTractoring(), $this->info->getInformationsAsString());
        self::assertSame(!$success, $holder->getSystemState(SystemType::TRACTOR_BEAM));
        self::assertSame(!$success, $this->em->find(Ship::class, 77)->isTractored());
        self::assertSame(67, $this->eps());
        self::assertGreaterThanOrEqual($before + 3600, $emitter->getCooldown());
        self::assertLessThanOrEqual(time() + 3600, $emitter->getCooldown());
        self::assertSame($targetDamage ? 95 : 100, $holder->getSpacecraftSystem(SystemType::TRACTOR_BEAM)->getStatus());
        self::assertSame($selfDamage ? max(0, $status - 5) : $status, $emitter->getStatus());
        foreach ([[$holder, $targetDamage], [$this->ship, $selfDamage]] as [$ship, $damaged]) {
            self::assertSame($damaged ? 83 : 100, $ship->getSpacecraftSystem(SystemType::EPS)->getStatus());
            self::assertSame($damaged ? 70 : 100, $ship->getSpacecraftSystem(SystemType::DEFLECTOR)->getStatus());
        }
    }

    public function testInvalidPulseNeverCostsEnergy(): void
    {
        $holder = $this->prepareBeam();
        $action = $this->getContainer()->get(EmitGravitonPulse::class);
        foreach ([SystemType::WARPDRIVE, SystemType::SHIELDS] as $type) {
            $this->ship->getSpacecraftSystem($type)->setMode(Mode::MODE_ON);
            $action->handle($this->context);
            $this->ship->getSpacecraftSystem($type)->setMode(Mode::MODE_OFF);
        }
        $this->ship->getSpacecraftSystem(SystemType::DEFLECTOR)->setStatus(0);
        $action->handle($this->context);
        $this->ship->getSpacecraftSystem(SystemType::DEFLECTOR)->setStatus(100);
        $emitter = $this->ship->getSpacecraftSystem(SystemType::GRAVITON_PULSE_EMITTER);
        $emitter->setStatus(0);
        $action->handle($this->context);
        $emitter->setStatus(100);
        $emitter->setCooldown(time() + 3600);
        $action->handle($this->context);
        $emitter->setCooldown(0);
        $holder->setTractoredShip($this->em->find(Ship::class, 78));
        $action->handle($this->context);
        self::assertSame(107, $this->eps());
        self::assertTrue($holder->isTractoring());
        self::assertNull($this->ship->getSpacecraftSystem(SystemType::GRAVITON_PULSE_EMITTER)->getCooldown());
    }

    private function eps(): int
    {
        return $this->getContainer()->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship)->getEpsSystemData()->getEps();
    }

    private function prepareScanner(): Colony
    {
        $colony = $this->em->find(Colony::class, 42);
        $colony->setUser($this->em->find(User::class, 102));
        $this->ship->setLocation($this->em->find(StarSystemMap::class, 204290));
        $this->install($this->ship, SystemType::PLANETARY_SCANNER);
        $this->install($this->ship, SystemType::LSS, Mode::MODE_ON);
        $wrapper = $this->getContainer()->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship);
        $wrapper->getLssSystemData()->setSensorRange(5)->update();
        $this->em->flush();
        $this->em->refresh($colony);
        request::setMockVars(['id' => 42, 'colonyid' => 42]);
        return $colony;
    }

    public function testScanUsesHalfOfEffectiveLssRangeRoundedUp(): void
    {
        $colony = $this->prepareScanner();
        $container = $this->getContainer();
        $target = $container->get(PlanetaryScanTarget::class);
        $wrapper = $container->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship);
        $map = $container->get(StarSystemMapRepositoryInterface::class);
        $position = $colony->getStarsystemMap();
        foreach ([1 => 1, 2 => 1, 3 => 2, 4 => 2, 5 => 3, 6 => 3] as $lss => $range) {
            $wrapper->getLssSystemData()->setSensorRange($lss)->update();
            foreach ([[0, 0, true], [-$range, $range, true], [$range, -$range, true], [$range + 1, 0, false], [0, -$range - 1, false]] as [$dx, $dy, $expected]) {
                $this->ship->setLocation($map->getByCoordinates($position->getSystemId(), $position->getSx() + $dx, $position->getSy() + $dy));
                self::assertSame($expected, $target->isAvailable($wrapper, $colony), sprintf('LSS %d, Versatz %d|%d', $lss, $dx, $dy));
            }
        }
    }

    public function testScanIsAbortedIfLssDamagePutsColonyOutOfRange(): void
    {
        $this->prepareScanner();
        $container = $this->getContainer();
        $this->em->wrapInTransaction(fn () => $container->get(StartPlanetaryScan::class)->handle($this->context));
        self::assertSame(SpacecraftStateEnum::PLANETARY_SCAN, $this->ship->getState());
        $this->ship->getSpacecraftSystem(SystemType::LSS)->setStatus(80);
        $time = $this->mock(StuTime::class);
        $time->shouldReceive('time')->andReturn($container->get(StuTime::class)->time() + 86400);
        $tick = $container->make(FinishPlanetaryScans::class, ['stuTime' => $time]);
        $messages = $this->em->getRepository(PrivateMessage::class);
        $before = $messages->count(['recip_user' => 102]);
        $this->em->wrapInTransaction(fn () => $tick->work());
        self::assertSame(SpacecraftStateEnum::NONE, $this->ship->getState());
        self::assertSame(0, $this->em->getRepository(ColonyScan::class)->count([]));
        self::assertSame($before, $messages->count(['recip_user' => 102]));
        self::assertStringContainsString('abgebrochen', $messages->findOneBy(['recip_user' => 101], ['id' => 'DESC'])->getText());
    }

    public static function scanRolls(): array
    {
        return [
            [100, 100, true],
            [99, 99, true],
            [99, 100, false],
            [1, 1, true],
            [1, 2, false],
        ];
    }

    #[DataProvider('scanRolls')]
    public function testScanUsesSystemStatusAtCompletion(int $status, int $roll, bool $success): void
    {
        $colony = $this->prepareScanner();
        $container = $this->getContainer();
        $action = $container->get(StartPlanetaryScan::class);
        $scans = $this->em->getRepository(ColonyScan::class);
        $messages = $this->em->getRepository(PrivateMessage::class);
        $owner = ['recip_user' => 102];
        $player = ['recip_user' => $this->ship->getUser()->getId()];
        $before = $messages->count($owner);
        $beforePlayer = $messages->count($player);
        $start = $container->get(StuTime::class)->time();
        $this->em->wrapInTransaction(fn () => $action->handle($this->context));
        self::assertSame(SpacecraftStateEnum::PLANETARY_SCAN, $this->ship->getState(), $this->info->getInformationsAsString());
        $action->handle($this->context);
        self::assertSame(57, $this->eps());
        $wrapper = $container->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship);
        $finish = $wrapper->getPlanetaryScannerSystemData()->finishTime;
        self::assertSame($start + 86400, $finish);
        $time = $this->mock(StuTime::class);
        $time->shouldReceive('time')->andReturn($finish - 1, $finish, $finish + 1);
        $random = $this->mock(StuRandom::class);
        $tick = $container->make(FinishPlanetaryScans::class, ['stuTime' => $time, 'random' => $random]);
        $this->em->wrapInTransaction(fn () => $tick->work());
        self::assertSame(0, $scans->count([]));
        self::assertSame($before, $messages->count($owner));
        self::assertSame($beforePlayer, $messages->count($player));

        $this->ship->getSpacecraftSystem(SystemType::PLANETARY_SCANNER)->setStatus($status);
        $random->shouldReceive('rand')->with(1, 100)->once()->andReturn($roll);
        $this->em->wrapInTransaction(fn () => $tick->work());
        $this->em->wrapInTransaction(fn () => $tick->work());
        self::assertSame(SpacecraftStateEnum::NONE, $this->ship->getState());
        self::assertFalse($this->ship->getSystemState(SystemType::PLANETARY_SCANNER));
        self::assertSame($beforePlayer + 1, $messages->count($player));
        $message = $messages->findOneBy($player, ['id' => 'DESC'])->getText();
        self::assertStringContainsString($colony->getName(), $message);
        self::assertStringContainsString($this->ship->getName(), $message);
        if (!$success) {
            self::assertStringContainsString('fehlgeschlagen', $message);
            self::assertSame(0, $scans->count([]));
            self::assertSame($before, $messages->count($owner));
            return;
        }

        self::assertStringContainsString('abgeschlossen', $message);
        self::assertSame(1, $scans->count([]));
        $scan = $scans->findOneBy(['colony' => $colony]);
        self::assertSame($this->ship->getUser(), $scan->getUser());
        self::assertSame(serialize($scans->getSurface(42)), $scan->getFieldData());
        self::assertSame($before + 1, $messages->count($owner));
    }

    public function testUninhabitedColonyIsRecordedWithoutOwnerMessage(): void
    {
        $colony = $this->prepareScanner();
        $colony->setUser($this->em->find(User::class, 1));
        $this->em->flush();
        $this->em->refresh($colony);
        $container = $this->getContainer();
        $messages = $this->em->getRepository(PrivateMessage::class);
        $before = $messages->count([]);
        $this->em->wrapInTransaction(fn () => $container->get(StartPlanetaryScan::class)->handle($this->context));
        self::assertSame($before, $messages->count([]));
        $time = $this->mock(StuTime::class);
        $time->shouldReceive('time')->andReturn($container->get(StuTime::class)->time() + 86400);
        $tick = $container->make(FinishPlanetaryScans::class, ['stuTime' => $time]);
        $this->em->wrapInTransaction(fn () => $tick->work());
        self::assertSame(1, $this->em->getRepository(ColonyScan::class)->count([]));
        self::assertSame($before + 1, $messages->count([]));
        self::assertStringContainsString('abgeschlossen', $messages->findOneBy([], ['id' => 'DESC'])->getText());
    }

    public function testInvalidScanIsFreeAndNeverStarts(): void
    {
        $this->prepareScanner();
        $action = $this->getContainer()->get(StartPlanetaryScan::class);
        $this->ship->getSpacecraftSystem(SystemType::SHIELDS)->setMode(Mode::MODE_ON);
        $action->handle($this->context);
        $this->ship->getSpacecraftSystem(SystemType::SHIELDS)->setMode(Mode::MODE_OFF);
        foreach ([204289, 204450] as $location) {
            $this->ship->setLocation($this->em->find(StarSystemMap::class, $location));
            $action->handle($this->context);
        }
        self::assertSame(107, $this->eps());
        self::assertSame(SpacecraftStateEnum::NONE, $this->ship->getState());
        self::assertFalse($this->ship->getSystemState(SystemType::PLANETARY_SCANNER));
    }

    public static function scanInterruptions(): array
    {
        return [
            ['flight'],
            ['shields'],
            ['offline', SystemType::NBS],
            ['offline', SystemType::LSS],
            ['offline', SystemType::PLANETARY_SCANNER],
            ['destroyed', SystemType::NBS],
            ['destroyed', SystemType::LSS],
            ['destroyed', SystemType::PLANETARY_SCANNER]
        ];
    }

    #[DataProvider('scanInterruptions')]
    public function testScanInterruption(string $event, ?SystemType $type = null): void
    {
        $this->prepareScanner();
        $container = $this->getContainer();
        $action = $container->get(StartPlanetaryScan::class);
        $this->em->wrapInTransaction(fn () => $action->handle($this->context));
        self::assertSame(SpacecraftStateEnum::PLANETARY_SCAN, $this->ship->getState());
        $wrapper = $container->get(SpacecraftWrapperFactoryInterface::class)->wrapShip($this->ship);
        $manager = $wrapper->getSpacecraftSystemManager();
        if ($event === 'flight') {
            $messages = $container->get(MessageCollection::class);
            $container->get(AstroMappingConsequence::class)->trigger($wrapper, $this->mock(FlightRouteInterface::class), $messages);
            self::assertStringContainsString('Oberflächenscan abgebrochen', $messages->getInformationDump()->getInformationsAsString());
        } elseif ($event === 'shields') {
            $manager->activate($wrapper, SystemType::SHIELDS);
        } elseif ($event === 'offline') {
            $manager->deactivate($wrapper, $type);
        } else {
            $this->ship->getSpacecraftSystem($type)->setStatus(0)->setMode(Mode::MODE_OFF);
            $manager->handleDestroyedSystem($wrapper, $type);
        }

        $this->em->flush();
        self::assertSame(SpacecraftStateEnum::NONE, $this->ship->getState());
        self::assertFalse($this->ship->getSystemState(SystemType::PLANETARY_SCANNER));
        self::assertNull($wrapper->getPlanetaryScannerSystemData()->colonyId);
        self::assertNull($wrapper->getPlanetaryScannerSystemData()->finishTime);
        $this->em->wrapInTransaction(fn () => $container->get(FinishPlanetaryScans::class)->work());
        self::assertSame(0, $this->em->getRepository(ColonyScan::class)->count([]));
    }
}
