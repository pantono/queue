<?php

namespace Pantono\Queue\Repository;

use Pantono\Database\Repository\DefaultRepository;
use Pantono\Queue\Model\QueueTask;
use Pantono\Queue\Model\Queue;
use Pantono\Queue\Model\QueueSubscription;
use DateTimeInterface;
use DateTime;
use Pantono\Queue\Filter\QueueTaskFilter;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;

class QueueRepository extends DefaultRepository
{
    /**
     * @return array<mixed>|null
     */
    public function getTaskById(int $id): ?array
    {
        return $this->selectSingleRow($this->appendTablePrefix('queue_task'), 'id', $id);
    }

    public function saveTask(QueueTask $task): void
    {
        $id = $this->insertOrUpdate($this->appendTablePrefix('queue_task'), 'id', $task->getId(), $task->getAllData());
        if ($id) {
            $task->setId($id);
        }
    }

    public function getQueueById(int $id): ?array
    {
        return $this->selectSingleRow($this->appendTablePrefix('queue'), 'id', $id);
    }

    public function getQueueByShortName(string $name): ?array
    {
        return $this->selectSingleRow($this->appendTablePrefix('queue'), 'short_name', $name);
    }

    public function getTasksInQueue(Queue $queue): array
    {
        $select = $this->getDb()->select('t.*')->from($this->appendTablePrefix('queue_task'), 't')
            ->innerJoin('t', $this->appendTablePrefix('queue_subscription'), 's', 't.subscription_id=s.id')
            ->andWhere('t.queue_id=:queue_id')
            ->setParameter('queue_id', $queue->getId());

        return $this->getDb()->fetchAll($select);
    }

    public function getAllQueues(): array
    {
        return $this->selectAll($this->appendTablePrefix('queue'));
    }

    public function saveQueue(Queue $queue): void
    {
        $data = [
            'name' => $queue->getName(),
            'short_name' => $queue->getShortName(),
            'date_created' => $queue->getDateCreated()->format('Y-m-d H:i:s'),
        ];
        $id = $this->insertOrUpdate($this->appendTablePrefix('queue'), 'id', $queue->getId(), $data);
        if ($id) {
            $queue->setId($id);
        }
    }

    public function getSubscriptionByTaskAndQueue(string $taskName, Queue $queue): ?array
    {
        return $this->selectRowByValues($this->appendTablePrefix('queue_subscription'), ['task_name' => $taskName, 'queue_id' => $queue->getId()]);
    }

    public function markSubscriptionsDeletedNotIn(Queue $queue, array $subs): int
    {
        if (count($subs)) {
            $this->getDb()->createQueryBuilder()->update($this->appendTablePrefix('queue_subscription'))
                ->set('deleted', ':deleted')
                ->setParameter('deleted', true, ParameterType::BOOLEAN)
                ->andWhere('queue_id=:queue_id')
                ->andWhere('id NOT IN (:subs)')
                ->setParameter('queue_id', $queue->getId())
                ->setParameter('subs', $subs, ArrayParameterType::INTEGER)
                ->executeQuery();
        }

        return 0;
    }

    public function saveSubscription(QueueSubscription $subscription): void
    {
        $id = $this->insertOrUpdate($this->appendTablePrefix('queue_subscription'), 'id', $subscription->getId(), $subscription->getAllData());
        if ($id) {
            $subscription->setId($id);
        }
    }

    public function getSubscribersForTask(string $task): array
    {
        return $this->selectRowsByValues($this->appendTablePrefix('queue_subscription'), ['task_name' => $task, 'deleted' => 0]);
    }

    public function getTaskCount(Queue $queue, DateTime $start, DateTime $end): int
    {
        $select = $this->getDb()->select('t')->from($this->appendTablePrefix('queue_task'), 't')
            ->andWhere('queue=:queue_id')
            ->andWhere('date_created >= :start')
            ->andWhere('date_created <= :end')
            ->setParameter('queue_id', $queue->getId())
            ->setParameter('start', $start->format('Y-m-d H:i:s'))
            ->setParameter('end', $end->format('Y-m-d H:i:s'));

        return $this->getCount($select);
    }

    public function getOutstandingTaskCount(Queue $queue): int
    {
        $select = $this->getDb()->select('t.*')->from($this->appendTablePrefix('queue_task'), 't')
            ->andWhere('t.queue=:queue_id')
            ->setParameter('queue_id', $queue->getId())
            ->andWhere('date_picked_up IS NULL');

        return $this->getCount($select);
    }

    public function getLateTasksInQueue(Queue $queue): int
    {
        $select = $this->getDb()->select('t.*')->from($this->appendTablePrefix('queue_task'), 't')
            ->andWhere('t.queue=:queue_id')
            ->andWhere('date_picked_up IS NULL')
            ->andWhere('date_created <= :date')
            ->setParameter('date', (new \DateTimeImmutable('-30 minute'))->format('Y-m-d H:i:s'))
            ->setParameter('queue_id', $queue->getId());

        return $this->getCount($select);
    }

    public function pruneQueueTasks(DateTimeInterface $beforeDate): void
    {
        $this->getDb()->delete(
            $this->appendTablePrefix('queue_task'),
            [
                'date_picked_up <= ? ' => $beforeDate->format('Y-m-d H:i:s'),
                'date_picked_up IS NOT NULL'
            ]
        );

        $this->getDb()->query('DELETE from ' . $this->appendTablePrefix('queue_task') . ' where date_picked_up IS NULL and date_created <= DATE_SUB(NOW(), INTERVAL 1 WEEK)');
    }

    public function getLateTasks(): array
    {
        $select = $this->getDb()->select('t.*')->from($this->appendTablePrefix('queue_task'), 't')
            ->andWhere('date_picked_up IS NULL')
            ->andWhere('date_created <= :date')
            ->setParameter('date', (new \DateTimeImmutable('-30 minute'))->format('Y-m-d H:i:s'));

        return $this->getDb()->fetchAll($select);
    }

    public function getErrors(DateTimeInterface $fromDate): array
    {
        $select = $this->getDb()->select('t.*')->from($this->appendTablePrefix('queue_task'), 't')
            ->andWhere('error IS NOT NULL')
            ->andWhere('date_created >= :date')
            ->setParameter('date', $fromDate->format('Y-m-d H:i:s'));

        return $this->getDb()->fetchAll($select);
    }

    public function getSubscriptionById(int $id): ?array
    {
        return $this->selectSingleRow($this->appendTablePrefix('queue_subscription'), 'id', $id);
    }

    public function getQueueTasksByFilter(QueueTaskFilter $filter): array
    {
        $select = $this->getDb()->select('t.*')->from($this->appendTablePrefix('queue_task'), 't')
            ->innerJoin('s', $this->appendTablePrefix('queue_subscription'), 's', 't.subscription_id=s.id');

        if ($filter->getCompleted() === true) {
            $select->andWhere('t.date_completed IS NOT NULL');
        }
        if ($filter->getCompleted() === false) {
            $select->andWhere('t.date_completed IS NULL');
        }
        if ($filter->getPickedUp() === true) {
            $select->andWhere('t.date_picked_up IS NOT NULL');
        }
        if ($filter->getPickedUp() === false) {
            $select->andWhere('t.date_picked_up IS NULL');
        }
        if ($filter->getDatePickedUpStart() !== null) {
            $select->andWhere('t.date_picked_up >= :date_picked_up_start')
                ->setParameter('date_picked_up_start', $filter->getDatePickedUpStart()->format('Y-m-d H:i:s'));
        }
        if ($filter->getDatePickedUpEnd() !== null) {
            $select->andWhere('t.date_picked_up <= :date_picked_up_end')
                ->setParameter('date_picked_up_end', $filter->getDatePickedUpEnd()->format('Y-m-d H:i:s'));
        }
        if ($filter->getDateCompletedStart() !== null) {
            $select->andWhere('t.date_completed >= :date_completed_start')
                ->setParameter('date_completed_start', $filter->getDateCompletedStart()->format('Y-m-d H:i:s'));
        }
        if ($filter->getDateCompletedEnd() !== null) {
            $select->andWhere('t.date_completed <= :date_completed_end')
                ->setParameter('date_completed_end', $filter->getDateCompletedEnd()->format('Y-m-d H:i:s'));
        }
        if ($filter->getDateCreatedStart() !== null) {
            $select->andWhere('t.date_created >= :date_created_start')
                ->setParameter('date_created_start', $filter->getDateCreatedStart()->format('Y-m-d H:i:s'));
        }
        if ($filter->getDateCreatedEnd() !== null) {
            $select->andWhere('t.date_created <= :date_created_end')
                ->setParameter('date_created_end', $filter->getDateCreatedEnd()->format('Y-m-d H:i:s'));
        }
        if ($filter->getSubscription() !== null) {
            $select->andWhere('t.subscription_id=:subscription')
                ->setParameter('subscription', $filter->getSubscription()->getId());
        }
        if ($filter->getTaskName() !== null) {
            $select->andWhere('s.task_name=:task_name')
                ->setParameter('task_name', $filter->getTaskName());
        }
        $this->applyCountAndLimit($select, $filter);
        return $this->getDb()->fetchAll($select);
    }

    public function getQueueStats(): array
    {
        $sql = <<<SQL
SELECT 'total' as name, COUNT(1) as cnt from {$this->appendTablePrefix('queue_task')}
UNION ALL
SELECT 'outstanding' as name, COUNT(1) from {$this->appendTablePrefix('queue_task')} where date_picked_up IS NULL
UNION ALL
SELECT 'error' as name, COUNT(1) from {$this->appendTablePrefix('queue_task')} where error is not null
UNION ALL
SELECT 'recent' as name, COUNT(1) as cnt from {$this->appendTablePrefix('queue_task')} where date_created >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
SQL;
        return $this->getDb()->fetchAll($sql);
    }
}
