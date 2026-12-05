<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use EMS\TableBundle\Render\TableRenderer;
use EMS\TableBundle\Twig\TableExtension;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->private()
        ->autowire(false);

    $services->set('ems_table.renderer', TableRenderer::class)
        ->args([service('translator')->nullOnInvalid()]);

    $services->set('ems_table.twig.extension', TableExtension::class)
        ->args([service('ems_table.renderer')])
        ->tag('twig.attribute_extension')
        ->tag('twig.runtime');
};
