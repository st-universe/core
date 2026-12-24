<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft\System;

use BadMethodCallException;
use InvalidArgumentException;

enum SpacecraftSystemTypeEnum: int
{
    case HULL = 0;
    case EPS = 1;
    case IMPULSEDRIVE = 2;
    case WARPCORE = 3;
    case COMPUTER = 4;
    case PHASER = 5;
    case TORPEDO = 6;
    case CLOAK = 7;
    case LSS = 8;
    case NBS = 9;
    case WARPDRIVE = 10;
    case SHIELDS = 11;
    case TACHYON_SCANNER = 12;
    case LIFE_SUPPORT = 13;
    case TRACTOR_BEAM = 14;
    case TROOP_QUARTERS = 15;
    case DEFLECTOR = 16;
    case ASTRO_LABORATORY = 17;
    case SUBSPACE_SCANNER = 18;
    case MATRIX_SCANNER = 19;
    case TORPEDO_STORAGE = 20;
    case SHUTTLE_RAMP = 21;
    case BEAM_BLOCKER = 22;
    case CONSTRUCTION_HUB = 23;
    case UPLINK = 24;
    case FUSION_REACTOR = 25;
    case TRANSWARP_COIL = 26;
    case TRACKER = 27;
    case THOLIAN_WEB = 28;
    case RPG_MODULE = 29;
    case SINGULARITY_REACTOR = 30;
    case BUSSARD_COLLECTOR = 31;
    case AGGREGATION_SYSTEM = 32;
    case WARPDRIVE_BOOSTER = 33;
    case WARPCORE_CHARGE_TRANSFER = 34;
    case GRAVITON_PULSE_EMITTER = 35;
    case PLANETARY_SCANNER = 36;

    private const array DESCRIPTIONS = [
        self::HULL->value => "Hülle",
        self::CLOAK->value => "Tarnung",
        self::NBS->value => "Nahbereichssensoren",
        self::LSS->value => "Langstreckensensoren",
        self::PHASER->value => "Strahlenwaffe",
        self::TORPEDO->value => "Projektilwaffe",
        self::WARPDRIVE->value => "Warpantrieb",
        self::EPS->value => "Energiesystem",
        self::IMPULSEDRIVE->value => "Impulsantrieb",
        self::COMPUTER->value => "Computer",
        self::SHIELDS->value => "Schilde",
        self::WARPCORE->value => "Warpkern",
        self::TACHYON_SCANNER->value => "Tachyonscanner",
        self::LIFE_SUPPORT->value => "Lebenserhaltungssystem",
        self::TRACTOR_BEAM->value => "Traktorstrahl",
        self::TROOP_QUARTERS->value => "Truppenquartiere",
        self::DEFLECTOR->value => "Deflektor",
        self::ASTRO_LABORATORY->value => "Astrometrisches Labor",
        self::SUBSPACE_SCANNER->value => "Subraumfeldsensoren",
        self::MATRIX_SCANNER->value => "Matrixsensoren",
        self::TORPEDO_STORAGE->value => "Torpedolager",
        self::SHUTTLE_RAMP->value => "Shuttlerampe",
        self::BEAM_BLOCKER->value => "Beamblocker",
        self::CONSTRUCTION_HUB->value => "Werfthub",
        self::UPLINK->value => "Uplink",
        self::FUSION_REACTOR->value => "Fusionsreaktor",
        self::TRANSWARP_COIL->value => "Transwarpspule",
        self::TRACKER->value => "Tracker",
        self::THOLIAN_WEB->value => "Netzemitter",
        self::RPG_MODULE->value => "RPG-Modul",
        self::SINGULARITY_REACTOR->value => "Singularitätsreaktor",
        self::BUSSARD_COLLECTOR->value => "Bussardkollektor",
        self::AGGREGATION_SYSTEM->value => "Aggregationssystem",
        self::WARPDRIVE_BOOSTER->value => "Warpantrieb Booster",
        self::WARPCORE_CHARGE_TRANSFER->value => "Warpkern Ladungstransfer",
        self::GRAVITON_PULSE_EMITTER->value => "Gravitonpulsemitter",
        self::PLANETARY_SCANNER->value => "Multiphasen-Sensormatrix",
    ];

    public function getDescription(): string
    {
        return self::DESCRIPTIONS[$this->value];
    }

    public function getGenericTemplate(): ?string
    {
        return match ($this) {
            self::ASTRO_LABORATORY,
            self::SHIELDS,
            self::RPG_MODULE,
            self::TACHYON_SCANNER,
            self::CONSTRUCTION_HUB,
            self::UPLINK,
            self::WARPDRIVE,
            self::CLOAK => 'html/spacecraft/system/systemWithOnOff.twig',
            self::THOLIAN_WEB,
            self::GRAVITON_PULSE_EMITTER,
            self::PLANETARY_SCANNER,
            self::SUBSPACE_SCANNER,
            self::AGGREGATION_SYSTEM,
            self::BUSSARD_COLLECTOR,
            self::WARPCORE_CHARGE_TRANSFER => 'html/spacecraft/system/openSettingsWhenHealthy.twig',
            default => null
        };
    }

    /**
     * the higher the number, the more important the system is
     */
    public function getPriority(): int
    {
        return match ($this) {
            self::LIFE_SUPPORT => 10,
            self::EPS => 6,
            self::WARPCORE,
            self::FUSION_REACTOR => 5,
            self::DEFLECTOR => 4,
            self::TROOP_QUARTERS,
            self::WARPDRIVE => 3,
            self::LSS,
            self::NBS => 2,
            self::SUBSPACE_SCANNER,
            self::CLOAK => 0,
            default => 1
        };
    }

    private const array ICONS = [
        self::SHIELDS->value => 'shldac',
        self::PHASER->value => 'act_phaser',
        self::TORPEDO->value => 'act_torp',
        self::SUBSPACE_SCANNER->value => 'subspace',
        self::CLOAK->value => 'tarn',
        self::TACHYON_SCANNER->value => 'decloak',
        self::RPG_MODULE->value => 'rpg',
        self::ASTRO_LABORATORY->value => 'map',
        self::CONSTRUCTION_HUB->value => 'rep',
        self::THOLIAN_WEB->value => 'net',
        self::AGGREGATION_SYSTEM->value => 'aggsys',
        self::BUSSARD_COLLECTOR->value => 'bussard',
        self::UPLINK->value => 'uplink',
        self::WARPDRIVE->value => 'warp',
        self::WARPCORE_CHARGE_TRANSFER->value => 'wct',
        self::GRAVITON_PULSE_EMITTER->value => 'gpulse',
        self::PLANETARY_SCANNER->value => 'planetscan',
    ];

    public function getIcon(): string
    {
        return self::ICONS[$this->value]
            ?? throw new BadMethodCallException(sprintf('no icon defined for system type: %s', $this->name));
    }

    public function isReloadOnActivation(): bool
    {
        return match ($this) {
            self::SUBSPACE_SCANNER => true,
            default => false
        };
    }

    public function canBeDamaged(): bool
    {
        return match ($this) {
            self::RPG_MODULE => false,
            default => true
        };
    }

    public static function getByName(string $name): SpacecraftSystemTypeEnum
    {
        foreach (self::cases() as $type) {
            if ($type->name === $name) {
                return $type;
            }
        }

        throw new InvalidArgumentException(sprintf('unknown spacecraft system type name: %s', $name));
    }
}
