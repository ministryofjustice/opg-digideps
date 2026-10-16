<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Sequence;

use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Ingest\AbstractStep;
use OPG\Digideps\Backend\Ingest\IngestParameters;
use OPG\Digideps\Backend\Ingest\Utility\FileSystemInterface;
use Psr\Log\LoggerInterface;

final class Sequencer
{
    /**
     * @var array<string, array<After>> $afters
     */
    private array $afters;
    /**
     * @var array<string, array<Trigger>> $triggers
     */
    private array $triggers;
    /**
     * @var array<class-string> $visited
     */
    private array $visited;
    /**
     * @var array<class-string> $steps
     */
    private array $steps;
    /**
     * @var array<class-string<AbstractStep>> $sequence
     */
    private array $sequence;

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $entityManager,
        private readonly IngestParameters $parameters,
        private readonly FileSystemInterface $fileSystem
    ) {
        $this->afters = [];
        $this->triggers = [];
        $this->clear();
    }

    private function clear(): void
    {
        $this->visited = [];
        $this->steps = [];
        $this->sequence = [];
    }

    /**
     * @template T of AbstractStep
     * @param class-string<T> $targetStep
     * @return array<AbstractStep>
     */
    public function getStepsFor(string $targetStep): array
    {
        $this->clear();
        $this->steps = $this->collectActiveSteps($targetStep);
        $this->visited = [];
        $this->schedule($targetStep);
        return array_map(fn (string $step) => $this->getStepInstance($step), $this->sequence);
    }

    /**
     * @template T of AbstractStep
     * @param class-string<T> $step
     * @return T
     */
    private function getStepInstance(string $step): AbstractStep
    {
        return new $step(
            $this->logger,
            $this->entityManager,
            $this->parameters,
            $this->fileSystem
        );
    }

    /**
     * @param class-string<AbstractStep> $step
     */
    private function schedule(string $step): void
    {
        if (in_array($step, $this->visited) && !in_array($step, $this->sequence)) {
            throw new \Exception("Circular Dependency");
        }
        $this->visited[] = $step;

        foreach ($this->getRequiredSteps($step) as $requiredStep) {
            if (!in_array($requiredStep, $this->sequence)) {
                $this->schedule($requiredStep);
            }
        }
        foreach ($this->getOptionalSteps($step) as $optionalStep) {
            if (!in_array($optionalStep, $this->sequence) && in_array($optionalStep, $this->steps)) {
                $this->schedule($optionalStep);
            }
        }

        $this->sequence[] = $step;

        foreach ($this->getTriggeredSteps($step) as $triggeredStep) {
            $this->schedule($triggeredStep);
        }
    }

    /**
     * @param class-string $step
     * @return array<class-string>
     */
    private function collectActiveSteps(string $step): array
    {
        if (in_array($step, $this->visited)) {
            return [];
        }
        $this->visited[] = $step;

        $requiredSteps = [
            ...$this->getRequiredSteps($step),
            ...$this->getTriggeredSteps($step),
        ];
        $steps = [...$requiredSteps];
        foreach ($requiredSteps as $requiredStep) {
            $steps = [...$steps, ...$this->collectActiveSteps($requiredStep)];
        }
        return array_values(array_unique($steps));
    }

    /**
     * @param class-string $step
     * @return array<class-string<AbstractStep>>
     */
    private function getRequiredSteps(string $step): array
    {
        $this->afters[$step] ??= array_map(fn (\ReflectionAttribute $step) => $step->newInstance(), new \ReflectionClass($step)->getAttributes(After::class));
        return array_map(fn (After $trigger) => $trigger->step, array_filter($this->afters[$step], fn (After $after) => $after->required));
    }

    /**
     * @param class-string $step
     * @return array<class-string<AbstractStep>>
     */
    private function getOptionalSteps(string $step): array
    {
        $this->afters[$step] ??= array_map(fn (\ReflectionAttribute $step) => $step->newInstance(), new \ReflectionClass($step)->getAttributes(After::class));
        return array_map(fn (After $trigger) => $trigger->step, array_filter($this->afters[$step], fn (After $after) => !$after->required));
    }

    /**
     * @param class-string $step
     * @return array<class-string<AbstractStep>>
     */
    private function getTriggeredSteps(string $step): array
    {
        $this->triggers[$step] ??= array_map(fn (\ReflectionAttribute $step) => $step->newInstance(), new \ReflectionClass($step)->getAttributes(Trigger::class));
        return array_map(fn (Trigger $trigger) => $trigger->step, $this->triggers[$step]);
    }
}
