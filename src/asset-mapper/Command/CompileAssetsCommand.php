<?php

declare(strict_types=1);

namespace Jield\AssetMapper\Command;

use Closure;
use Jield\AssetMapper\AssetBuilder;
use Override;
use Symfony\Component\AssetMapper\Command\AssetMapperCompileCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'asset-map:compile', description: 'Build and publish versioned assets')]
final class CompileAssetsCommand extends Command
{
    /** @param Closure(): AssetMapperCompileCommand $createMapperCommand */
    public function __construct(
        private readonly AssetBuilder $builder,
        private readonly Closure $createMapperCommand,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->builder->build();

        return ($this->createMapperCommand)()->run(new ArrayInput([]), $output);
    }
}
