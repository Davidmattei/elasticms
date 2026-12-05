<?php

declare(strict_types=1);

use EMS\CoreBundle\Controller\Admin\TableDemoController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return function (RoutingConfigurator $routes) {
    $routes->add('emsco_admin_table_demo', '/')
        ->controller(TableDemoController::class)
        ->methods(['GET']);
};
