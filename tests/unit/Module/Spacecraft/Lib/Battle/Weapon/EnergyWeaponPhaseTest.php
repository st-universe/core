<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\Lib\Battle\Weapon;

use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\EventDispatcher\EventDispatcherInterface;
use Stu\Component\Borg\BorgSphereAttackContext;
use Stu\Component\Building\BuildingManagerInterface;
use Stu\Component\Spacecraft\Event\SpacecraftShotEvent;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Lib\Map\FieldTypeEffectEnum;
use Stu\Module\Colony\Lib\Damage\ApplyBuildingDamageInterface;
use Stu\Module\Control\StuRandom;
use Stu\Module\History\Lib\EntryCreatorInterface;
use Stu\Module\Ship\Lib\ShipWrapperInterface;
use Stu\Module\Spacecraft\Lib\Battle\Party\BattlePartyInterface;
use Stu\Module\Spacecraft\Lib\Battle\Provider\EnergyAttackerInterface;
use Stu\Module\Spacecraft\Lib\Battle\Provider\SpacecraftAttacker;
use Stu\Module\Spacecraft\Lib\Battle\SpacecraftAttackCauseEnum;
use Stu\Module\Spacecraft\Lib\Damage\ApplyDamageInterface;
use Stu\Module\Spacecraft\Lib\Destruction\SpacecraftDestructionCauseEnum;
use Stu\Module\Spacecraft\Lib\Destruction\SpacecraftDestructionInterface;
use Stu\Module\Spacecraft\Lib\Message\MessageCollectionInterface;
use Stu\Module\Spacecraft\Lib\Message\MessageFactoryInterface;
use Stu\Module\Spacecraft\Lib\Message\MessageInterface;
use Stu\Orm\Entity\Map;
use Stu\Orm\Entity\Ship;
use Stu\Orm\Entity\SpacecraftCondition;
use Stu\Orm\Entity\SpacecraftRump;
use Stu\Orm\Entity\User;
use Stu\Orm\Entity\Weapon;
use Stu\Orm\Repository\UserRepositoryInterface;
use Stu\Orm\Repository\WeaponRepositoryInterface;
use Stu\StuTestCase;

class EnergyWeaponPhaseTest extends StuTestCase
{
    /** @var MockInterface&UserRepositoryInterface */
    protected $userRepository;
    /** @var MockInterface&WeaponRepositoryInterface */
    protected $weaponRepository;
    /** @var MockInterface&EntryCreatorInterface */
    protected $entryCreator;
    /** @var MockInterface&ApplyDamageInterface */
    protected $applyDamage;
    /** @var MockInterface&ApplyBuildingDamageInterface */
    protected $applyBuildingDamage;
    /** @var MockInterface&BuildingManagerInterface */
    protected $buildingManager;
    private MockInterface&SpacecraftDestructionInterface $spacecraftDestruction;
    private MockInterface&StuRandom $stuRandom;
    private MockInterface&MessageFactoryInterface $messageFactory;
    private MockInterface&EventDispatcherInterface $eventDispatcher;
    private BorgSphereAttackContext $borgSphereAttackContext;

    private EnergyWeaponPhaseInterface $subject;

    #[\Override]
    public function setUp(): void
    {
        parent::setUp();
        $this->userRepository = $this->mock(UserRepositoryInterface::class);
        $this->weaponRepository = $this->mock(WeaponRepositoryInterface::class);
        $this->entryCreator = $this->mock(EntryCreatorInterface::class);
        $this->applyDamage = $this->mock(ApplyDamageInterface::class);
        $this->applyBuildingDamage = $this->mock(ApplyBuildingDamageInterface::class);
        $this->buildingManager = $this->mock(BuildingManagerInterface::class);
        $this->stuRandom = $this->mock(StuRandom::class);
        $this->messageFactory = $this->mock(MessageFactoryInterface::class);
        $this->spacecraftDestruction = $this->mock(SpacecraftDestructionInterface::class);
        $this->eventDispatcher = $this->mock(EventDispatcherInterface::class);
        $this->borgSphereAttackContext = new BorgSphereAttackContext();

        $this->subject = new EnergyWeaponPhase(
            $this->userRepository,
            $this->entryCreator,
            $this->applyDamage,
            $this->applyBuildingDamage,
            $this->buildingManager,
            $this->stuRandom,
            $this->messageFactory,
            $this->spacecraftDestruction,
            $this->initLoggerUtil(),
            $this->eventDispatcher,
            $this->borgSphereAttackContext
        );
    }

    /** @return iterable<string, array{bool}> */
    public static function stoppingHits(): iterable
    {
        yield 'target destroyed' => [false];
        yield 'sphere newly disabled' => [true];
    }

    #[DataProvider('stoppingHits')]
    public function testFireStopsAfterTheFirstDestroyingOrDisablingHit(bool $disabled): void
    {
        $source = $this->mock(Ship::class);
        $attacker = $this->mock(SpacecraftAttacker::class);
        $attacker->shouldReceive('getSpacecraft')->once()->andReturn($source);
        $target = $this->mock(Ship::class);
        $condition = new SpacecraftCondition($target)->setShield(20)->setHull(80);
        $targetWrapper = $this->mock(ShipWrapperInterface::class);
        $weapon = $this->mock(Weapon::class);
        $user = $this->mock(User::class);
        $targetUser = $this->mock(User::class);
        $targetRump = $this->mock(SpacecraftRump::class);
        $targetPool = $this->mock(BattlePartyInterface::class);
        $messages = $this->mock(MessageCollectionInterface::class);
        $message = $this->mock(MessageInterface::class);
        $location = $this->mock(Map::class);

        $targetId = 42;

        $targetPool->shouldReceive('getRandomActiveMember')
            ->withNoArgs()
            ->twice()
            ->andReturn($targetWrapper);
        $targetPool->shouldReceive('isDefeated')
            ->withNoArgs()
            ->times($disabled ? 1 : 2)
            ->andReturn(false, true);

        $attacker->shouldReceive('getPhaserVolleys')
            ->withNoArgs()
            ->once()
            ->andReturn(2);
        $attacker->shouldReceive('getPhaserState')
            ->withNoArgs()
            ->once()
            ->andReturn(true);
        $attacker->shouldReceive('hasSufficientEnergy')
            ->with(1)
            ->andReturn(true);
        $attacker->shouldReceive('getWeapon')
            ->withNoArgs()
            ->andReturn($weapon);
        $attacker->shouldReceive('getFiringMode')
            ->withNoArgs()
            ->andReturn(1);
        $attacker->shouldReceive('reduceEps')
            ->with(1)
            ->once();
        $attacker->shouldReceive('getUserId')
            ->withNoArgs()
            ->andReturn(888);
        $attacker->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("ATTACKER");
        $attacker->shouldReceive('getHitChance')
            ->withNoArgs()
            ->andReturn(100);
        $attacker->shouldReceive('getWeaponDamage')
            ->with(true)
            ->andReturn(100);
        $attacker->shouldReceive('getPhaserShieldDamageFactor')
            ->withNoArgs()
            ->andReturn(100);
        $attacker->shouldReceive('getPhaserHullDamageFactor')
            ->withNoArgs()
            ->andReturn(100);
        $attacker->shouldReceive('getLocation')
            ->withNoArgs()
            ->andReturn($location);
        $attacker->shouldReceive('isAvoidingHullHits')
            ->with($target)
            ->andReturn(false);

        $location->shouldReceive('getFieldType->hasEffect')
            ->with(FieldTypeEffectEnum::HIT_CHANCE_INTERFERENCE)
            ->andReturn(false);
        $location->shouldReceive('getFieldType->hasEffect')
            ->with(FieldTypeEffectEnum::EVADE_CHANCE_INTERFERENCE)
            ->andReturn(false);

        $user->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn(888);

        $targetWrapper->shouldReceive('get')
            ->withNoArgs()
            ->andReturn($target);
        $targetWrapper->shouldReceive('getComputerSystemDataMandatory->getEvadeChance')
            ->withNoArgs()
            ->andReturn(0);

        $target->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn($targetId);
        $target->shouldReceive('isCloaked')
            ->withNoArgs()
            ->andReturn(false);
        $target->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("TARGET");
        $target->shouldReceive('getUser')
            ->withNoArgs()
            ->andReturn($targetUser);
        $target->shouldReceive('getCondition')
            ->withNoArgs()
            ->andReturn($condition);
        $target->shouldReceive('isStation')
            ->withNoArgs()
            ->andReturn(false);
        $target->shouldReceive('getBuildplan')
            ->withNoArgs()
            ->andReturn(null);
        $target->shouldReceive('getRump')
            ->withNoArgs()
            ->andReturn($targetRump);
        $target->shouldReceive('getSectorString')
            ->withNoArgs()
            ->andReturn("SECTOR");
        $target->shouldReceive('getLocation')
            ->withNoArgs()
            ->andReturn($location);
        $target->shouldReceive('hasComputer')
            ->withNoArgs()
            ->andReturn(true);

        $targetRump->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("RUMP");
        $targetRump->shouldReceive('getPrestige')
            ->withNoArgs()
            ->andReturn(0);

        $targetUser->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn(999);

        $weapon->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("WEAPON");
        $weapon->shouldReceive('getCriticalChance')
            ->withNoArgs()
            ->andReturn(0);
        $weapon->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn(123);
        $weapon->shouldReceive('getFiringMode')
            ->withNoArgs()
            ->andReturn(1);

        $this->stuRandom->shouldReceive('rand')
            ->with(1, 100)
            ->andReturn(0);
        $this->stuRandom->shouldReceive('rand')
            ->with(1, 10000)
            ->andReturn(0);

        $this->applyDamage->shouldReceive('damage')
            ->with(Mockery::any(), $targetWrapper, $message)
            ->once()
            ->andReturnUsing(function () use ($disabled, $target, $condition): void {
                $condition->setShield(0)->setHull($disabled ? 80 : 0)->setIsDestroyed(!$disabled);
                if ($disabled) {
                    $this->borgSphereAttackContext->stopBattleAfterDisabling($target);
                }
            });

        $this->eventDispatcher->shouldReceive('dispatch')
            ->once()
            ->andReturnUsing(static function (SpacecraftShotEvent $shot) use ($source, $target, $disabled): SpacecraftShotEvent {
                self::assertSame($source, $shot->source);
                self::assertSame($target, $shot->target);
                self::assertSame(SpacecraftSystemTypeEnum::PHASER, $shot->weapon);
                self::assertTrue($shot->hit);
                self::assertTrue($shot->shieldDamage);
                self::assertSame(!$disabled, $shot->hullDamage);
                return $shot;
            });

        if ($disabled) {
            $this->spacecraftDestruction->shouldNotReceive('destroy');
        } else {
            $this->spacecraftDestruction->shouldReceive('destroy')
                ->with(
                    $attacker,
                    $targetWrapper,
                    SpacecraftDestructionCauseEnum::SHIP_FIGHT,
                    $message
                )
                ->once();
        }

        $messages->shouldReceive('add')
            ->with($message)
            ->once();

        $this->messageFactory->shouldReceive('createMessage')
            ->with(888, 999)
            ->once()
            ->andReturn($message);

        $message->shouldReceive('add')
            ->with('Die ATTACKER feuert mit einem WEAPON auf die TARGET')
            ->once();

        $this->userRepository->shouldReceive('find')
            ->with(888)
            ->once()
            ->andReturn($user);

        $this->subject->fire($attacker, $targetPool, SpacecraftAttackCauseEnum::SHIP_FIGHT, $messages);
    }

    public function testFireExpectNoSecondShotOnFirstTargetIfFirstTargetDestroyed(): void
    {
        $attacker = $this->mock(EnergyAttackerInterface::class);
        $target = $this->mock(Ship::class);
        $target2 = $this->mock(Ship::class);
        $targetWrapper = $this->mock(ShipWrapperInterface::class);
        $targetWrapper2 = $this->mock(ShipWrapperInterface::class);
        $weapon = $this->mock(Weapon::class);
        $user = $this->mock(User::class);
        $targetUser = $this->mock(User::class);
        $targetRump = $this->mock(SpacecraftRump::class);
        $targetPool = $this->mock(BattlePartyInterface::class);
        $messages = $this->mock(MessageCollectionInterface::class);
        $message = $this->mock(MessageInterface::class);
        $message2 = $this->mock(MessageInterface::class);
        $location = $this->mock(Map::class);

        $targetId = 42;
        $target2Id = 43;

        $targetPool->shouldReceive('getRandomActiveMember')
            ->withNoArgs()
            ->times(2)
            ->andReturn($targetWrapper, $targetWrapper2);
        $targetPool->shouldReceive('isDefeated')
            ->withNoArgs()
            ->times(3)
            ->andReturn(false, false, true);

        $attacker->shouldReceive('getPhaserVolleys')
            ->withNoArgs()
            ->once()
            ->andReturn(3);
        $attacker->shouldReceive('getPhaserState')
            ->withNoArgs()
            ->twice()
            ->andReturn(true);
        $attacker->shouldReceive('hasSufficientEnergy')
            ->with(1)
            ->andReturn(true);
        $attacker->shouldReceive('getWeapon')
            ->withNoArgs()
            ->andReturn($weapon);
        $attacker->shouldReceive('getFiringMode')
            ->withNoArgs()
            ->andReturn(2);
        $attacker->shouldReceive('reduceEps')
            ->with(1)
            ->twice();
        $attacker->shouldReceive('getUserId')
            ->withNoArgs()
            ->andReturn(888);
        $attacker->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("ATTACKER");
        $attacker->shouldReceive('getHitChance')
            ->withNoArgs()
            ->andReturn(100);
        $attacker->shouldReceive('getWeaponDamage')
            ->with(true)
            ->andReturn(100);
        $attacker->shouldReceive('getPhaserShieldDamageFactor')
            ->withNoArgs()
            ->andReturn(100);
        $attacker->shouldReceive('getPhaserHullDamageFactor')
            ->withNoArgs()
            ->andReturn(100);
        $attacker->shouldReceive('getLocation')
            ->withNoArgs()
            ->andReturn($location);
        $attacker->shouldReceive('isAvoidingHullHits')
            ->with($target)
            ->andReturn(false);
        $attacker->shouldReceive('isAvoidingHullHits')
            ->with($target2)
            ->andReturn(false);

        $location->shouldReceive('getFieldType->hasEffect')
            ->with(FieldTypeEffectEnum::HIT_CHANCE_INTERFERENCE)
            ->andReturn(false);
        $location->shouldReceive('getFieldType->hasEffect')
            ->with(FieldTypeEffectEnum::EVADE_CHANCE_INTERFERENCE)
            ->andReturn(false);

        $user->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn(888);

        $targetWrapper->shouldReceive('get')
            ->withNoArgs()
            ->andReturn($target);
        $targetWrapper->shouldReceive('getComputerSystemDataMandatory->getEvadeChance')
            ->withNoArgs()
            ->andReturn(0);

        $targetWrapper2->shouldReceive('get')
            ->withNoArgs()
            ->andReturn($target2);
        $targetWrapper2->shouldReceive('getComputerSystemDataMandatory->getEvadeChance')
            ->withNoArgs()
            ->andReturn(0);

        $target->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn($targetId);
        $target->shouldReceive('isCloaked')
            ->withNoArgs()
            ->andReturn(false);
        $target->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("TARGET");
        $target->shouldReceive('getUser')
            ->withNoArgs()
            ->andReturn($targetUser);
        $target->shouldReceive('getCondition->isDestroyed')
            ->withNoArgs()
            ->andReturn(true);
        $target->shouldReceive('isStation')
            ->withNoArgs()
            ->andReturn(false);
        $target->shouldReceive('getBuildplan')
            ->withNoArgs()
            ->andReturn(null);
        $target->shouldReceive('getRump')
            ->withNoArgs()
            ->andReturn($targetRump);
        $target->shouldReceive('getSectorString')
            ->withNoArgs()
            ->andReturn("SECTOR");
        $target->shouldReceive('getLocation')
            ->withNoArgs()
            ->andReturn($location);
        $target->shouldReceive('hasComputer')
            ->withNoArgs()
            ->andReturn(true);

        $target2->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn($target2Id);
        $target2->shouldReceive('isCloaked')
            ->withNoArgs()
            ->andReturn(false);
        $target2->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("TARGET2");
        $target2->shouldReceive('getUser')
            ->withNoArgs()
            ->andReturn($targetUser);
        $target2->shouldReceive('getCondition->isDestroyed')
            ->withNoArgs()
            ->andReturn(true);
        $target2->shouldReceive('isStation')
            ->withNoArgs()
            ->andReturn(false);
        $target2->shouldReceive('getBuildplan')
            ->withNoArgs()
            ->andReturn(null);
        $target2->shouldReceive('getRump')
            ->withNoArgs()
            ->andReturn($targetRump);
        $target2->shouldReceive('getSectorString')
            ->withNoArgs()
            ->andReturn("SECTOR");
        $target2->shouldReceive('getLocation')
            ->withNoArgs()
            ->andReturn($location);
        $target2->shouldReceive('hasComputer')
            ->withNoArgs()
            ->andReturn(true);

        $targetRump->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("RUMP");
        $targetRump->shouldReceive('getPrestige')
            ->withNoArgs()
            ->andReturn(0);

        $targetUser->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn(999);

        $weapon->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("WEAPON");
        $weapon->shouldReceive('getCriticalChance')
            ->withNoArgs()
            ->andReturn(0);
        $weapon->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn(123);
        $weapon->shouldReceive('getFiringMode')
            ->withNoArgs()
            ->andReturn(1);

        $this->stuRandom->shouldReceive('rand')
            ->with(1, 100)
            ->andReturn(0);
        $this->stuRandom->shouldReceive('rand')
            ->with(1, 10000)
            ->andReturn(0);

        $this->applyDamage->shouldReceive('damage')
            ->with(Mockery::any(), $targetWrapper, $message);
        $this->applyDamage->shouldReceive('damage')
            ->with(Mockery::any(), $targetWrapper2, $message2);

        $this->spacecraftDestruction->shouldReceive('destroy')
            ->with(
                $attacker,
                $targetWrapper,
                SpacecraftDestructionCauseEnum::SHIP_FIGHT,
                $message
            )
            ->once();
        $this->spacecraftDestruction->shouldReceive('destroy')
            ->with(
                $attacker,
                $targetWrapper2,
                SpacecraftDestructionCauseEnum::SHIP_FIGHT,
                $message2
            )
            ->once();

        $messages->shouldReceive('add')
            ->with($message)
            ->once();
        $messages->shouldReceive('add')
            ->with($message2)
            ->once();

        $this->messageFactory->shouldReceive('createMessage')
            ->with(888, 999)
            ->twice()
            ->andReturn($message, $message2);

        $message->shouldReceive('add')
            ->with('Die ATTACKER feuert mit einem WEAPON auf die TARGET')
            ->once();
        $message2->shouldReceive('add')
            ->with('Die ATTACKER feuert mit einem WEAPON auf die TARGET2')
            ->once();

        $this->userRepository->shouldReceive('find')
            ->with(888)
            ->twice()
            ->andReturn($user);

        $this->subject->fire($attacker, $targetPool, SpacecraftAttackCauseEnum::SHIP_FIGHT, $messages);
    }

    public function testFireExpectNoShotIfAttackerAvoidsHittingHull(): void
    {
        $attacker = $this->mock(EnergyAttackerInterface::class);
        $target = $this->mock(Ship::class);
        $targetWrapper = $this->mock(ShipWrapperInterface::class);
        $weapon = $this->mock(Weapon::class);
        $targetPool = $this->mock(BattlePartyInterface::class);
        $messages = $this->mock(MessageCollectionInterface::class);

        $targetId = 42;

        $targetPool->shouldReceive('getRandomActiveMember')
            ->withNoArgs()
            ->twice()
            ->andReturn($targetWrapper);
        $targetPool->shouldReceive('isDefeated')
            ->withNoArgs()
            ->once()
            ->andReturn(false);

        $attacker->shouldReceive('getPhaserVolleys')
            ->withNoArgs()
            ->once()
            ->andReturn(2);
        $attacker->shouldReceive('getPhaserState')
            ->withNoArgs()
            ->once()
            ->andReturn(true);
        $attacker->shouldReceive('hasSufficientEnergy')
            ->with(1)
            ->andReturn(true);
        $attacker->shouldReceive('getWeapon')
            ->withNoArgs()
            ->andReturn($weapon);
        $attacker->shouldReceive('getFiringMode')
            ->withNoArgs()
            ->andReturn(1);
        $attacker->shouldReceive('reduceEps')
            ->with(1)
            ->once();
        $attacker->shouldReceive('getName')
            ->withNoArgs()
            ->andReturn("ATTACKER");
        $attacker->shouldReceive('getHitChance')
            ->withNoArgs()
            ->andReturn(100);
        $attacker->shouldReceive('isAvoidingHullHits')
            ->with($target)
            ->andReturn(true);

        $targetWrapper->shouldReceive('get')
            ->withNoArgs()
            ->andReturn($target);

        $target->shouldReceive('getId')
            ->withNoArgs()
            ->andReturn($targetId);

        $weapon->shouldReceive('getFiringMode')
            ->withNoArgs()
            ->andReturn(1);

        $this->stuRandom->shouldReceive('rand')
            ->with(1, 100)
            ->andReturn(0);
        $this->stuRandom->shouldReceive('rand')
            ->with(1, 10000)
            ->andReturn(0);

        $this->subject->fire($attacker, $targetPool, SpacecraftAttackCauseEnum::SHIP_FIGHT, $messages);
    }
}
