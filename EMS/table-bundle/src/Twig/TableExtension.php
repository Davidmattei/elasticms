<?php

declare(strict_types=1);

namespace EMS\TableBundle\Twig;

use EMS\TableBundle\Render\TableRenderer;
use EMS\TableBundle\Table\TableConfig;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

final readonly class TableExtension
{
    public function __construct(private TableRenderer $renderer)
    {
    }

    /** @param array<string, mixed> $config */
    #[AsTwigFunction(name: 'ems_table', needsEnvironment: true, isSafe: ['html'])]
    public function table(Environment $twig, array $config): string
    {
        return $this->renderer->render($twig, TableConfig::fromArray($config));
    }

    /** @param array<string, mixed> $config */
    #[AsTwigFunction(name: 'ems_table_payload', needsEnvironment: true)]
    public function payload(Environment $twig, array $config): string
    {
        return \json_encode($this->renderer->payload($twig, TableConfig::fromArray($config)), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
