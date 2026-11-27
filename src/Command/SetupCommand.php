<?php
declare(strict_types=1);
namespace App\Command;

use App\Infrastructure\StateStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:setup', description: 'Create the application storage without changing existing data.')]
final class SetupCommand extends Command
{
    public function __construct(private StateStore $store) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->store->initialize();
        $output->writeln('<info>Datenspeicher bereit.</info>');
        return Command::SUCCESS;
    }
}
