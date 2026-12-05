<?php

declare(strict_types=1);

namespace EMS\CoreBundle\Controller\Admin;

use EMS\CoreBundle\Core\Table\DemoTableType;
use EMS\CoreBundle\Core\UI\Page\Navigation;
use EMS\CoreBundle\Core\UI\Page\Page;

final class TableDemoController
{
    public function __invoke(): Page
    {
        return new Page(context: [
            'title' => 'Table demo',
            'icon' => 'fa fa-table',
            'breadcrumb' => Navigation::admin()->add(text: 'Table demo', icon: 'fa fa-table'),
            'tables' => [
                ['title' => 'Users (320 generated rows)', 'id' => 'table-demo-users', 'selectable' => true, 'options' => ['dataset' => DemoTableType::DATASET_USERS]],
                ['title' => 'Sort edge cases (no search, one page size)', 'id' => 'table-demo-edge-cases', 'selectable' => false, 'options' => ['dataset' => DemoTableType::DATASET_EDGE_CASES]],
                ['title' => 'Empty table', 'id' => 'table-demo-empty', 'selectable' => true, 'options' => ['dataset' => DemoTableType::DATASET_EMPTY]],
            ],
            'tableType' => DemoTableType::NAME,
        ], template: 'page/table_demo.html.twig');
    }
}
