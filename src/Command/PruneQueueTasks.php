<?php

namespace Pantono\Queue\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Pantono\Queue\QueueManager;

class PruneQueueTasks extends Command
{
    private QueueManager $queueManager;

    public function __construct(QueueManager $queueManager)
    {
        $this->queueManager = $queueManager;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('queue:prune-tasks');
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->write('Pruning tasks....');

        $this->queueManager->pruneQueueTasks();
        $output->writeln('Done');
        return 0;
    }
}
