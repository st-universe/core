<?php

declare(strict_types=1);

namespace Stu\Html;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Stu\Config\Init;
use Stu\Module\Control\ViewControllerInterface;
use Stu\Module\Logging\StuLogger;
use Stu\TwigTestCase;

class DefaultViewsControllerTest extends TwigTestCase
{
    private string $snapshotKey = '';

    #[\Override]
    protected function getSnapshotId(): string
    {
        return new ReflectionClass($this)->getShortName() . '--' .
            $this->snapshotKey;
    }

    public static function getDefaultViewsControllerDataProvider(): array
    {
        $definedImplementations =  Init::getContainer()
            ->getDefinedImplementationsOf(ViewControllerInterface::class, true);

        return $definedImplementations
            ->map(fn (ViewControllerInterface $viewController): array => [$definedImplementations->indexOf($viewController)])
            ->filter(fn (array $array): bool => str_ends_with($array[0], '-DEFAULT_VIEW') && !str_starts_with($array[0], 'GAME_VIEWS'))
            ->filter(fn (array $array): bool => in_array($array[0], ['COMMUNICATION_VIEWS-DEFAULT_VIEW', 'INDEX_VIEWS-DEFAULT_VIEW'], true))
            ->toArray();
    }

    #[DataProvider('getDefaultViewsControllerDataProvider')]
    public function testHandle(string $key): void
    {
        $this->snapshotKey = $key;

        $viewValue = strtolower(explode('_', $key, 2)[0]);

        StuLogger::logf('viewValue %s', $viewValue);

        $this->renderSnapshot(
            101,
            Init::getContainer()
                ->getDefinedImplementationsOf(ViewControllerInterface::class, true)->get($key),
            [
                'view' => $viewValue,
                'switch' => 1
            ]
        );
    }
}
