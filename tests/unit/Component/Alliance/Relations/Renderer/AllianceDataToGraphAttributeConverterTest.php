<?php

declare(strict_types=1);

namespace Stu\Component\Alliance\Relations\Renderer;

use JBBCode\Parser;
use Mockery\MockInterface;
use Noodlehaus\ConfigInterface;
use Stu\Component\Faction\FactionEnum;
use Stu\Orm\Entity\Alliance;
use Stu\Orm\Entity\Faction;
use Stu\StuTestCase;

class AllianceDataToGraphAttributeConverterTest extends StuTestCase
{
    private MockInterface&Parser $bbCodeParser;

    private MockInterface&ConfigInterface $config;

    private AllianceDataToGraphAttributeConverter $subject;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->bbCodeParser = $this->mock(Parser::class);
        $this->config = $this->mock(ConfigInterface::class);

        $this->subject = new AllianceDataToGraphAttributeConverter(
            $this->bbCodeParser,
            $this->config
        );
    }

    public function testConvertNameConverts(): void
    {
        $name = 'some-name';
        $parsedName = 'some-parsed-name';
        $specialCharacters = '<>&"\'\\' . PHP_EOL;

        $alliance = $this->mock(Alliance::class);

        $alliance->shouldReceive('getName')
            ->withNoArgs()
            ->once()
            ->andReturn($name . $specialCharacters);

        $this->bbCodeParser->shouldReceive('parse')
            ->with($name . $specialCharacters)
            ->once()
            ->andReturnSelf();
        $this->bbCodeParser->shouldReceive('getAsText')
            ->withNoArgs()
            ->once()
            ->andReturn($parsedName);

        self::assertSame(
            $parsedName,
            $this->subject->convertName($alliance)
        );
    }

    public function testGetFrameColorReturnMappedFactionColor(): void
    {
        $alliance = $this->mock(Alliance::class);
        $faction = $this->mock(Faction::class);

        $alliance->shouldReceive('getFaction')
            ->withNoArgs()
            ->once()
            ->andReturn($faction);
        $faction->shouldReceive('getId')
            ->withNoArgs()
            ->once()
            ->andReturn(FactionEnum::FACTION_FEDERATION->value);

        self::assertSame(
            '#0000ff',
            $this->subject->getFrameColor($alliance)
        );
    }

    public function testGetFrameColorUsesStoredColorForAdditionalFaction(): void
    {
        $alliance = $this->mock(Alliance::class);
        $faction = $this->mock(Faction::class);
        $alliance->shouldReceive('getFaction')->once()->andReturn($faction);
        $faction->shouldReceive('getId')->once()->andReturn(9876);
        $faction->shouldReceive('getDarkerColor')->once()->andReturn('#123456');

        self::assertSame('#123456', $this->subject->getFrameColor($alliance));
    }

    public function testGetFrameColorReturnsRgbCodeIfSet(): void
    {
        $alliance = $this->mock(Alliance::class);

        $rgbCode = 'some-code';

        $alliance->shouldReceive('getFaction')
            ->withNoArgs()
            ->once()
            ->andReturnNull();
        $alliance->shouldReceive('getRgbCode')
            ->withNoArgs()
            ->once()
            ->andReturn($rgbCode);

        self::assertSame(
            $rgbCode,
            $this->subject->getFrameColor($alliance)
        );
    }

    public function testGetFrameColorReturnsDefaultValue(): void
    {
        $alliance = $this->mock(Alliance::class);

        $default = 'some-code';

        $alliance->shouldReceive('getFaction')
            ->withNoArgs()
            ->once()
            ->andReturnNull();
        $alliance->shouldReceive('getRgbCode')
            ->withNoArgs()
            ->once()
            ->andReturn('');

        self::assertSame(
            $default,
            $this->subject->getFrameColor($alliance, $default)
        );
    }

    public function testGetUrlReturnsAbsoluteUrlForCurrentRequestHost(): void
    {
        $serverBackup = $_SERVER;

        try {
            $_SERVER['HTTP_HOST'] = 'www.stuniverse.de';
            $_SERVER['HTTPS'] = 'on';
            unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['SERVER_NAME']);

            $alliance = $this->mock(Alliance::class);

            $allianceId = 666;

            $alliance->shouldReceive('getId')
                ->withNoArgs()
                ->once()
                ->andReturn($allianceId);

            self::assertSame(
                sprintf(
                    'https://www.stuniverse.de/alliance.php?id=%d',
                    $allianceId
                ),
                $this->subject->getUrl($alliance)
            );
        } finally {
            $_SERVER = $serverBackup;
        }
    }

    public function testGetUrlFallsBackToConfiguredBaseUrl(): void
    {
        $serverBackup = $_SERVER;
        $alliance = $this->mock(Alliance::class);

        $allianceId = 666;
        $baseUrl = 'some-url/';

        try {
            unset(
                $_SERVER['HTTP_HOST'],
                $_SERVER['SERVER_NAME'],
                $_SERVER['HTTPS'],
                $_SERVER['HTTP_X_FORWARDED_PROTO']
            );

            $alliance->shouldReceive('getId')
                ->withNoArgs()
                ->once()
                ->andReturn($allianceId);

            $this->config->shouldReceive('get')
                ->with('game.base_url')
                ->once()
                ->andReturn($baseUrl);

            self::assertSame(
                sprintf(
                    'some-url/alliance.php?id=%d',
                    $allianceId
                ),
                $this->subject->getUrl($alliance)
            );
        } finally {
            $_SERVER = $serverBackup;
        }
    }

    public function testGetFillColorReturnsValueForNpcAlliance(): void
    {
        $alliance = $this->mock(Alliance::class);

        $alliance->shouldReceive('isNpcAlliance')
            ->withNoArgs()
            ->once()
            ->andReturnTrue();

        self::assertSame(
            '#2b2b2b',
            $this->subject->getFillColor($alliance)
        );
    }

    public function testGetFillColorReturnsValueForNonNpcAlliance(): void
    {
        $alliance = $this->mock(Alliance::class);

        $alliance->shouldReceive('isNpcAlliance')
            ->withNoArgs()
            ->once()
            ->andReturnFalse();

        self::assertSame(
            '#4b4b4b',
            $this->subject->getFillColor($alliance)
        );
    }
}
