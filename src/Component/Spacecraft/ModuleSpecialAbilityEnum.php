<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft;

use Doctrine\Common\Collections\Collection;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Orm\Entity\ModuleSpecial;

enum ModuleSpecialAbilityEnum: int
{
    case CLOAK = 1;
    case RPG = 2;
    case TACHYON_SCANNER = 4;
    case TROOP_QUARTERS = 5;
    case ASTRO_LABORATORY = 6;
    case SUBSPACE_FIELD_SENSOR = 7;
    case MATRIX_SENSOR = 8;
    case TORPEDO_STORAGE = 9;
    case SHUTTLE_RAMP = 10;
    case TRANSWARP_COIL = 11;
    case HIROGEN_TRACKER = 12;
    case THOLIAN_WEB = 13;
    case BUSSARD_COLLECTOR = 14;
    case AGGREGATION_SYSTEM = 15;
    case WARPDRIVE_BOOST = 16;
    case ION_STORM_DAMAGE_REDUCTION = 17;
    case WARPCORE_CHARGE_TRANSFER = 18;
    case GRAVITON_PULSE_EMITTER = 19;
    case PLANETARY_SCANNER = 20;

    private const array DESCRIPTIONS = [
        self::CLOAK->value => 'Tarnung',
        self::RPG->value => 'RPG-Schiff',
        self::TACHYON_SCANNER->value => 'Tachyon-Scanner',
        self::TROOP_QUARTERS->value => 'Truppen-Quartiere',
        self::ASTRO_LABORATORY->value => 'Astrometrie-Labor',
        self::SUBSPACE_FIELD_SENSOR->value => 'Subraumfeldsensor',
        self::MATRIX_SENSOR->value => 'Matrix-Sensor',
        self::TORPEDO_STORAGE->value => 'Torpedo-Lager',
        self::SHUTTLE_RAMP->value => 'Shuttle-Rampe',
        self::TRANSWARP_COIL->value => 'Transwarpspule',
        self::HIROGEN_TRACKER->value => 'Tracker-Device',
        self::THOLIAN_WEB->value => 'Tholianischer Netzemitter',
        self::BUSSARD_COLLECTOR->value => 'Bussard-Kollektor',
        self::AGGREGATION_SYSTEM->value => 'Aggregationssystem',
        self::WARPDRIVE_BOOST->value => 'Warpdrive Boost',
        self::ION_STORM_DAMAGE_REDUCTION->value => 'Ionensturmresistenz',
        self::WARPCORE_CHARGE_TRANSFER->value => 'Warpkern Ladungstransfer',
        self::GRAVITON_PULSE_EMITTER->value => 'Gravitonpulsemitter',
        self::PLANETARY_SCANNER->value => 'Multiphasen-Sensormatrix',
    ];

    public function getDescription(): string
    {
        return self::DESCRIPTIONS[$this->value];
    }

    private const array SYSTEM_TYPES = [
        self::CLOAK->value => SpacecraftSystemTypeEnum::CLOAK,
        self::RPG->value => SpacecraftSystemTypeEnum::RPG_MODULE,
        self::TACHYON_SCANNER->value => SpacecraftSystemTypeEnum::TACHYON_SCANNER,
        self::TROOP_QUARTERS->value => SpacecraftSystemTypeEnum::TROOP_QUARTERS,
        self::ASTRO_LABORATORY->value => SpacecraftSystemTypeEnum::ASTRO_LABORATORY,
        self::SUBSPACE_FIELD_SENSOR->value => SpacecraftSystemTypeEnum::SUBSPACE_SCANNER,
        self::MATRIX_SENSOR->value => SpacecraftSystemTypeEnum::MATRIX_SCANNER,
        self::TORPEDO_STORAGE->value => SpacecraftSystemTypeEnum::TORPEDO_STORAGE,
        self::SHUTTLE_RAMP->value => SpacecraftSystemTypeEnum::SHUTTLE_RAMP,
        self::TRANSWARP_COIL->value => SpacecraftSystemTypeEnum::TRANSWARP_COIL,
        self::HIROGEN_TRACKER->value => SpacecraftSystemTypeEnum::TRACKER,
        self::THOLIAN_WEB->value => SpacecraftSystemTypeEnum::THOLIAN_WEB,
        self::BUSSARD_COLLECTOR->value => SpacecraftSystemTypeEnum::BUSSARD_COLLECTOR,
        self::AGGREGATION_SYSTEM->value => SpacecraftSystemTypeEnum::AGGREGATION_SYSTEM,
        self::WARPDRIVE_BOOST->value => SpacecraftSystemTypeEnum::WARPDRIVE_BOOSTER,
        self::WARPCORE_CHARGE_TRANSFER->value => SpacecraftSystemTypeEnum::WARPCORE_CHARGE_TRANSFER,
        self::GRAVITON_PULSE_EMITTER->value => SpacecraftSystemTypeEnum::GRAVITON_PULSE_EMITTER,
        self::PLANETARY_SCANNER->value => SpacecraftSystemTypeEnum::PLANETARY_SCANNER,
    ];

    public function getSystemType(): ?SpacecraftSystemTypeEnum
    {
        return self::SYSTEM_TYPES[$this->value] ?? null;
    }

    public function hasCorrespondingModule(): bool
    {
        return match ($this) {
            self::RPG => false,
            default => true
        };
    }

    /** @return array<int> */
    public static function getValueArray(): array
    {
        return array_map(
            fn (ModuleSpecialAbilityEnum $enum): int => $enum->value,
            ModuleSpecialAbilityEnum::cases()
        );
    }

    /**
     * @param Collection<int, ModuleSpecial> $specials
     */
    public static function getHash(Collection $specials): ?int
    {
        $result = 0;

        foreach ($specials as $special) {
            $result += 2 ** ($special->getSpecialId()->value - 1);
        }

        return $result === 0 ? null : (int)$result;
    }
}
