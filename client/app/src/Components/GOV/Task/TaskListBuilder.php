<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\GOV\Task;

class TaskListBuilder
{
    /**
     * @var array<Task> $items
     */
    private array $items;

    public function __construct()
    {
        $this->items = [];
    }

    public function addItem(
        string $name,
        string $status,
        string $url,
        string $callToAction,
        ?string $colour = null,
        ?string $description = null,
        bool $descriptionHidden = false
    ): TaskListBuilder {
        $this->items[] = new Task($name, $status, $url, $callToAction, $colour, $description, $descriptionHidden);
        return $this;
    }

    public function makeList(): TaskList
    {
        return new TaskList(...$this->items);
    }
}
