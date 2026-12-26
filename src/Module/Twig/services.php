<?php

declare(strict_types=1);

namespace Stu\Module\Twig;

use Psr\Container\ContainerInterface;
use Stu\Component\Asset\AssetVersioning;
use Stu\Component\Asset\AssetVersioningInterface;
use Stu\Component\Borg\BorgAssimilationCapture;
use Stu\Component\Borg\BorgAssimilationPresentation;
use Stu\Component\Spacecraft\TrumfieldImage;
use Stu\Extension\ExtensionAssetMap;
use Stu\Extension\ExtensionRegistry;
use Stu\Module\Config\StuConfigInterface;
use Stu\Orm\Repository\BorgSphereRepositoryInterface;
use Stu\Orm\Repository\ShipRepositoryInterface;
use Twig\Environment;

use function DI\autowire;
use function DI\get;

return [
    AssetVersioningInterface::class => static fn (ContainerInterface $c): AssetVersioningInterface => new AssetVersioning(
        $c->get(StuConfigInterface::class)->getGameSettings()->getWebroot(),
        $c->get(StuConfigInterface::class)->getGameSettings()->getAssetsPath(),
        $c->get(ExtensionAssetMap::class)
    ),
    Environment::class => function (ContainerInterface $c): Environment {
        $stuConfig = $c->get(StuConfigInterface::class);

        $templatePath = realpath(
            sprintf(
                '%s/../html',
                $stuConfig->getGameSettings()->getWebroot()
            )
        );

        $cache = false;
        if (!$stuConfig->getDebugSettings()->isDebugMode()) {
            $cache = sprintf(
                '%s/stu/%s/twig',
                $stuConfig->getGameSettings()->getTempDir(),
                $stuConfig->getGameSettings()->getVersion()
            );
        }

        $loader = new TrustedTemplateLoader($templatePath ?: []);
        $extensions = $c->get(ExtensionRegistry::class);
        foreach ($extensions->all() as $extension) {
            foreach ($extension['templates'] ?? [] as $namespace => $path) {
                $loader->addPath($extension['directory'] . '/' . $path, $namespace);
            }
        }

        $environment = new Environment($loader, [
            'cache' => $cache,
        ]);
        $environment->addGlobal('EXTENSIONS', $extensions);
        $environment->addGlobal('TRUMFIELD_IMAGES', new TrumfieldImage($stuConfig->getGameSettings()->getAssetsPath()));
        return $environment;
    },
    TwigPageInterface::class => autowire(TwigPage::class),
    TwigHelper::class => autowire(TwigHelper::class)
        ->constructorParameter('borgSphereRepository', get(BorgSphereRepositoryInterface::class))
        ->constructorParameter('borgAssimilationPresentation', get(BorgAssimilationPresentation::class))
        ->constructorParameter('borgAssimilationCapture', get(BorgAssimilationCapture::class))
        ->constructorParameter('borgAssimilationShips', get(ShipRepositoryInterface::class))
];
