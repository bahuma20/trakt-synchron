<?php
declare(strict_types=1);
namespace App\Command;

use App\Matching\HistoryMatcher;
use App\Synchronkartei\SynchronkarteiClient;
use App\Trakt\WatchHistory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:check-speaker', description: 'Check selected speaker credits against the real local Trakt history.')]
final class CheckSpeakerCommand extends Command
{
    public function __construct(private SynchronkarteiClient $sk, private WatchHistory $history, private HistoryMatcher $matcher) { parent::__construct(); }
    protected function configure(): void
    {
        $this->addArgument('key', InputArgument::REQUIRED, 'Synchronkartei person key')
            ->addOption('title', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only check credits with this exact title')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum credits (1–100)', '25');
    }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $key = $input->getArgument('key');
        if (!preg_match('/^[A-Za-z0-9_-]+$/D', $key)) { $output->writeln('<error>Invalid person key.</error>'); return Command::INVALID; }
        $speaker = $this->sk->filmography('/person/'.$key.'/sprecher');
        $titles = $input->getOption('title');
        $credits = array_values(array_filter($speaker['credits'], static fn ($credit) => !$titles || in_array($credit['title'], $titles, true)));
        $credits = array_slice($credits, 0, max(1, min(100, (int) $input->getOption('limit'))));
        $snapshot = $this->history->snapshot();
        $output->writeln($speaker['name'].': '.count($snapshot['movies']).' watched movies, '.count($snapshot['shows']).' watched shows');
        foreach ($this->matcher->batch($credits, $snapshot) as $credit) {
            $output->writeln(sprintf('%s (%s) | %s | %s | %s', $credit['title'], $credit['year'], $credit['actor'], $credit['role'], $credit['status']));
        }
        return Command::SUCCESS;
    }
}
