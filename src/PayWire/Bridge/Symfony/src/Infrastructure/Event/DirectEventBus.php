<?php

declare(strict_types=1);

namespace PayWire\Bridge\Symfony\Infrastructure\Event;

use Doctrine\ORM\EntityManagerInterface;
use PayWire\Core\Application\EventBus;
use Symfony\Component\Messenger\MessageBusInterface;

final class DirectEventBus implements EventBus
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $realEventBus,
    ) {
    }

    public function commitAll(\Generator $releaseEvents): void
    {
        $this->entityManager->flush();

        foreach ($releaseEvents as $event) {
            $this->realEventBus->dispatch($event);
        }
    }
}
