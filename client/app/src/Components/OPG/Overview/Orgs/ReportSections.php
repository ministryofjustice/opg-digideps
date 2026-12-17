<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Components\OPG\Overview\Orgs;

use OPG\Digideps\Frontend\Components\GOV\Task\TaskList;
use OPG\Digideps\Frontend\Components\GOV\Task\TaskListBuilder;
use OPG\Digideps\Frontend\Entity\Report\Report;
use OPG\Digideps\Frontend\Service\ReportSectionsMetaService;
use OPG\Digideps\Frontend\Twig\Filters;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent]
final class ReportSections
{
    public ?TaskList $list = null;

    /**
     * @var array<string, array<string, string>> $text
     */
    private array $text = [];

    private array $parameters = [];

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ReportSectionsMetaService $metaService,
    ) {
    }

    public function mount(Report $report): void
    {
        $this->parameters = [
            '%client%' => $report->getClient()->getFirstname(),
            '%count%' => ''
        ];

        $this->text = $this->makeText($report);
        $this->list = $this->makeList($report);
    }

    private function makeList(Report $report): TaskList
    {
        $builder = new TaskListBuilder();
        foreach ($report->getAvailableSections() as $section) {
            $sectionConfig = $this->sectionsConfig($report, $section);
            // TODO work around due to no status updates after section is done/submitted, remove after DDLS-1916
            $statusTagColour = $sectionConfig['needsAttention'] ? 'needs-attention' : $sectionConfig['status'];

            if (!empty($sectionConfig)) {
                $builder->addItem(
                    $this->text[$section]['title'],
                    $this->text[$section]['status'],
                    $sectionConfig['link'],
                    $this->text[$section]['callToAction'],
                    Filters::statusToTagColour($statusTagColour),
                    $this->text[$section]['description'],
                    true
                );
            }
        }

        return $builder->makeList();
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function makeText(Report $report): array
    {
        $sections = [];
        foreach ($report->getAvailableSections() as $section) {
            $sectionConfig = $this->sectionsConfig($report, $section);
            $this->parameters['%count%'] = $sectionConfig['numOfRecords'];

            $statusText = match(true) {
                $sectionConfig['needsAttention'] =>
                    $this->translate('labels.needs-attention'),
                $section === 'balance',
                $sectionConfig['status'] === 'done',
                $sectionConfig['status'] === 'low-assets-done' =>
                    $this->translate("{$section}.label.{$sectionConfig['status']}"),
                default =>
                    $this->translate("labels.{$sectionConfig['status']}")
            };

            $callToActionText = match(true) {
                $section === 'balance' =>
                    $this->translate('labels.labels.callToAction.hasRecords'),
                $sectionConfig['status'] === 'not-started' =>
                    $this->translate('labels.callToAction.notStarted'),
                default =>
                    $this->translate('labels.labels.callToAction.default'),
            };

            $sections[$section] = [
                'title' => $this->translate("{$section}.subSectionTitle"),
                'description' => $this->translate("{$section}.subSectionDescription"),
                'status' => $statusText,
                'callToAction' => $callToActionText,
            ];
        }

        return $sections;
    }

    /**
     * @return array{
     *      link: string,
     *      needsAttention: bool,
     *      section: string,
     *      status: string,
     *      numOfRecords: int|null
     *  }
     */
    private function sectionsConfig(Report $report, string $section): array
    {
        /* @phpstan-ignore return.type */
        return $this->metaService->getSectionParams($report, $section);
    }

    private function translate(string $id): string
    {
        try {
            return $this->translator->trans($id, $this->parameters, 'report-overview');
        } catch (\Throwable $t) {
            return "{$t}";
        }
    }
}
