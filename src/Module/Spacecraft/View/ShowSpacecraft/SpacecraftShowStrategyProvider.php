<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\View\ShowSpacecraft;

use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use Stu\Component\Spacecraft\SpacecraftTypeEnum;
use Stu\Config\StuContainer;
use Stu\Extension\ExtensionRegistry;

final class SpacecraftShowStrategyProvider
{
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly ExtensionRegistry $extensions
    ) {}

    public function get(SpacecraftTypeEnum $type): SpacecraftTypeShowStragegyInterface
    {
        $strategies = match (true) {
            $this->extensions->all() === [] => $this->container->get(SpacecraftTypeShowStragegyInterface::class),
            $this->container instanceof StuContainer => $this->container->getDefinedImplementationsOf(SpacecraftTypeShowStragegyInterface::class)->toArray(),
            default => []
        };
        $strategy = is_array($strategies) ? ($strategies[$type->value] ?? null) : null;

        if (!$strategy instanceof SpacecraftTypeShowStragegyInterface) {
            throw new InvalidArgumentException('this should not happen');
        }

        return $strategy;
    }
}
