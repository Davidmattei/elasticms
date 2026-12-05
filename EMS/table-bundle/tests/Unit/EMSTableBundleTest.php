<?php

declare(strict_types=1);

namespace EMS\TableBundle\Tests\Unit;

use EMS\TableBundle\EMSTableBundle;
use EMS\TableBundle\Table\TableTypeInterface;
use EMS\TableBundle\Tests\Fixtures\UsersTableType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Twig\Environment;

final class EMSTableBundleTest extends TestCase
{
    public function testContainerCompilesWithEmptyConfig(): void
    {
        $bundle = new EMSTableBundle();
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);
        self::assertSame('ems_table', $extension->getAlias());

        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', \sys_get_temp_dir());
        $container->setParameter('kernel.secret', 'test');
        $container->register('router', UrlGenerator::class)->setSynthetic(true);
        $container->register('twig', Environment::class)->setSynthetic(true);
        $container->register('users_table', UsersTableType::class)->setAutoconfigured(true);
        $container->registerExtension($extension);
        $container->loadFromExtension('ems_table', []);
        $bundle->build($container);
        $container->compile();

        self::assertTrue($container->isCompiled());
        self::assertTrue($container->has('ems_table.controller.data'));
        self::assertTrue($container->getDefinition('users_table')->hasTag(TableTypeInterface::TAG));
    }

    public function testBundlePathIsPackageRoot(): void
    {
        $bundle = new EMSTableBundle();

        self::assertDirectoryExists($bundle->getPath().'/templates');
        self::assertDirectoryExists($bundle->getPath().'/translations');
    }
}
