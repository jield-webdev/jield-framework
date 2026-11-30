<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Jield\Mvc\View\Renderer\PhpRenderer;
use Jield\Twig\View\TwigRenderer;
use Laminas\View\Renderer\PhpRenderer as LaminasPhpRenderer;
use Laminas\View\Renderer\RendererInterface;

return [
    [
        'types'   => [
            TwigRenderer::class,
            'ZfcTwig\View\TwigRenderer',
            PhpRenderer::class,
            LaminasPhpRenderer::class,
            RendererInterface::class,
        ],
        'methods' => [
            'render' => ['nameOrModel' => 'templateNameOrModel', 'values' => 'variables'],
        ],
    ],
    [
        'types'   => [EntityManager::class, EntityManagerInterface::class],
        'methods' => [
            'contains'      => ['entity' => 'object'],
            'persist'       => ['entity' => 'object'],
            'remove'        => ['entity' => 'object'],
            'detach'        => ['entity' => 'object'],
            'refresh'       => ['entity' => 'object'],
            'getRepository' => ['entityName' => 'className']
        ],
    ],
    [
        'types'   => [\Doctrine\DBAL\Statement::class],
        'methods' => [
            'executeQuery'  => ['entity' => 'object'],
            'persist'       => ['entity' => 'object'],
            'remove'        => ['entity' => 'object'],
            'detach'        => ['entity' => 'object'],
            'refresh'       => ['entity' => 'object'],
            'getRepository' => ['entityName' => 'className']
        ],
    ],
];
