<?php

declare(strict_types=1);

namespace Stu\Extension;

use Psr\Container\ContainerInterface;
use RuntimeException;
use Stu\Lib\Interaction\EntityWithInteractionCheckInterface;
use Stu\Module\Admin\Lib\RumpCreatorData;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Control\Component\View\ViewControllerContext;
use Stu\Module\Game\Lib\View\Provider\ViewComponentProviderInterface;
use Stu\Orm\Entity\SpacecraftRump;

final class ExtensionHooks
{
    public function __construct(private ExtensionRegistry $registry, private ContainerInterface $container) {}

    public function view(string $hook, ViewControllerContext $game): void
    {
        foreach ($this->registry->handlers($hook) as $class) {
            $handler = $this->container->get($class);
            if (!$handler instanceof ViewComponentProviderInterface) {
                throw new RuntimeException('Invalid extension view handler');
            }
            $handler->setTemplateVariables($game);
        }
    }

    public function readRumpData(ActionControllerContext $context, int $rumpId): RumpCreatorData|false
    {
        $data = [];
        foreach ($this->registry->handlers('admin.rump') as $class) {
            $values = $this->rumpEditor($class)->read($context, $rumpId);
            if ($values === false) {
                return false;
            }
            $data[$class] = $values;
        }
        return new RumpCreatorData($data);
    }

    public function saveRumpData(SpacecraftRump $rump, RumpCreatorData $data): void
    {
        foreach ($this->registry->handlers('admin.rump') as $class) {
            $this->rumpEditor($class)->save($rump, $data->get($class));
        }
    }

    private function rumpEditor(string $class): RumpEditorInterface
    {
        $editor = $this->container->get($class);
        if (!$editor instanceof RumpEditorInterface) {
            throw new RuntimeException('Invalid extension rump editor');
        }
        return $editor;
    }

    public function interaction(EntityWithInteractionCheckInterface $source, EntityWithInteractionCheckInterface $target): ?string
    {
        foreach ($this->registry->handlers('interaction') as $class) {
            $handler = $this->container->get($class);
            if (!$handler instanceof InteractionGuardInterface) {
                throw new RuntimeException('Invalid extension interaction guard');
            }
            $reason = $handler->getRefusalReason($source, $target);
            if ($reason !== null) {
                return $reason;
            }
        }
        return null;
    }
}
