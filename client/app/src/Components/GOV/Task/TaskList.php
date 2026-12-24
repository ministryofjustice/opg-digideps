<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\GOV\Task;

final class TaskList
{
    /**
     * @var array<Task>
     */
    public array $tasks;

    public function __construct(Task ...$tasks)
    {
        $this->tasks = $tasks;
    }
}
