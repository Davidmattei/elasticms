<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use EMS\TableBundle\Controller\TableDataController;
use EMS\TableBundle\Render\TableRenderer;
use EMS\TableBundle\Security\TableSigner;
use EMS\TableBundle\Table\TableFactory;
use EMS\TableBundle\Table\TableTypeInterface;
use EMS\TableBundle\Twig\TableExtension;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->private()
        ->autowire(false);

    $services->set('ems_table.signer', TableSigner::class)
        ->args([param('kernel.secret')]);

    $services->set('ems_table.factory', TableFactory::class)
        ->args([tagged_locator(TableTypeInterface::TAG, indexAttribute: 'name')]);

    $services->set('ems_table.renderer', TableRenderer::class)
        ->args([
            service('ems_table.signer'),
            service('router'),
            service('translator')->nullOnInvalid(),
        ]);

    $services->set('ems_table.twig.extension', TableExtension::class)
        ->args([service('ems_table.factory'), service('ems_table.renderer')])
        ->tag('twig.attribute_extension')
        ->tag('twig.runtime');

    $services->set('ems_table.controller.data', TableDataController::class)
        ->public()
        ->args([
            service('ems_table.signer'),
            service('ems_table.factory'),
            service('ems_table.renderer'),
            service('twig'),
        ])
        ->tag('controller.service_arguments');
};
