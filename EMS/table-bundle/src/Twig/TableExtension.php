<?php

declare(strict_types=1);

namespace EMS\TableBundle\Twig;

use EMS\TableBundle\Render\TableRenderer;
use EMS\TableBundle\Table\TableFactory;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

final readonly class TableExtension
{
    public function __construct(private TableFactory $factory, private TableRenderer $renderer)
    {
    }

    /** @param array<string, mixed> $options */
    #[AsTwigFunction(name: 'ems_table', needsEnvironment: true, isSafe: ['html'])]
    public function table(Environment $twig, string $type, array $options = []): string
    {
        return $this->renderer->render($twig, $this->factory->create($type, $options));
    }
}
