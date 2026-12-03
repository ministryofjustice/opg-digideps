<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Controller\Admin\Client;

use OPG\Digideps\Common\Report\ReportReplacement;
use OPG\Digideps\Common\Validating\ValidatingArray;
use OPG\Digideps\Common\Validating\ValidationException;
use OPG\Digideps\Frontend\Admin\ReportService;
use OPG\Digideps\Frontend\Components\OPG\Review\Section;
use OPG\Digideps\Frontend\Controller\AbstractController;
use OPG\Digideps\Frontend\Entity\Report\Checklist;
use OPG\Digideps\Frontend\Entity\Report\Report;
use OPG\Digideps\Frontend\Entity\Report\ReviewChecklist;
use OPG\Digideps\Frontend\Entity\Report\UnsubmittedSection;
use OPG\Digideps\Frontend\Entity\SynchronisableInterface;
use OPG\Digideps\Frontend\Entity\User;
use OPG\Digideps\Frontend\Exception\ReportNotSubmittedException;
use OPG\Digideps\Frontend\Form\Admin\CloseReportConfirmType;
use OPG\Digideps\Frontend\Form\Admin\CloseReportType;
use OPG\Digideps\Frontend\Form\Admin\ManageActiveReportType;
use OPG\Digideps\Frontend\Form\Admin\ManageReportConfirmType;
use OPG\Digideps\Frontend\Form\Admin\ManageSubmittedReportType;
use OPG\Digideps\Frontend\Form\Admin\ReportChecklistType;
use OPG\Digideps\Frontend\Form\Admin\ReportRestoreType;
use OPG\Digideps\Frontend\Form\Admin\ReportRestoreTypeParameter;
use OPG\Digideps\Frontend\Form\Admin\ReviewChecklistType;
use OPG\Digideps\Frontend\Report\ReportSectionService;
use OPG\Digideps\Frontend\Service\Audit\AuditEvents;
use OPG\Digideps\Frontend\Service\Client\Internal\ReportApi;
use OPG\Digideps\Frontend\Service\Client\RestClient;
use OPG\Digideps\Frontend\Service\ParameterStoreService;
use OPG\Digideps\Frontend\Service\ReportSubmissionService;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Error\Error;

#[Route(path: '/admin/report/{id}/', requirements: ['id' => '\d+'])]
class ReportController extends AbstractController
{
    public function __construct(
        private readonly RestClient $restClient,
        private readonly ReportApi $reportApi,
        private readonly FormFactoryInterface $formFactory,
        private readonly ReportSectionService $reportSectionService,
        private readonly ParameterStoreService $parameterStore,
        private readonly ReportService $reportService,
        private readonly TranslatorInterface $translator
    ) {
    }

    #[Route(path: 'checklist', name: 'admin_report_checklist')]
    #[IsGranted(attribute: 'ROLE_ADMIN')]
    #[Template('@App/Admin/Client/Report/checklist.html.twig')]
    public function checklistAction(Request $request, string $id): RedirectResponse|array
    {
        $report = $this->reportApi->getReport(
            intval($id),
            array_merge(
                ReportApi::$reportGroupsAll,
                [
                    'report-checklist', 'checklist-information', 'last-modified', 'user', 'previous-report-data', 'action', 'report-submitted-by', 'synchronisation',
                ]
            )
        );

        if (!$report->getSubmitted() && empty($report->getUnSubmitDate())) {
            throw new ReportNotSubmittedException('Cannot lodge a checklist for an incomplete report');
        }

        $checklist = $report->getChecklist();
        $checklist = empty($checklist) ? new Checklist($report) : $checklist;

        /** @var Form $form */
        $form = $this->createForm(ReportChecklistType::class, $checklist, ['report' => $report]);
        $form->handleRequest($request);

        /** @var SubmitButton $buttonClicked */
        $buttonClicked = $form->getClickedButton();

        /**
         * @var ReviewChecklist $reviewChecklist
         */
        $reviewChecklist = $this->restClient->get('report/' . $report->getId() . '/checklist', ReviewChecklist::class);
        $reviewChecklist->setReport($report);
        /** @var Form $reviewForm */
        $reviewForm = $this->createForm(ReviewChecklistType::class, $reviewChecklist);
        $reviewForm->handleRequest($request);

        if ($reviewForm->isSubmitted() && $reviewForm->isValid()) {
            /** @var SubmitButton $button */
            $button = $reviewForm->getClickedButton();
            if ($button->getName() === ReviewChecklistType::SUBMIT_ACTION) {
                $reviewChecklist->setIsSubmitted(true);
            }

            if (!empty($reviewChecklist->getId())) {
                $this->restClient->put('report/' . $report->getId() . '/checklist', $reviewChecklist);
            } else {
                $this->restClient->post('report/' . $report->getId() . '/checklist', $reviewChecklist);
            }

            if ($button->getName() === ReviewChecklistType::SUBMIT_ACTION) {
                $this->queueChecklistForSyncing($report->getId());
                return $this->redirect($this->generateUrl('admin_report_checklist_submitted', ['id' => $report->getId()]));
            } else {
                $this->addFlash('notice', 'Review checklist saved');

                return $this->redirect($this->generateUrl('admin_report_checklist', ['id' => $report->getId()]) . '#anchor-fullReview-checklist');
            }
        }

        if ($buttonClicked instanceof SubmitButton) {
            $checklist->setButtonClicked($buttonClicked->getName());
        }

        if ($form->isSubmitted() && $form->isValid()) {
            if (!empty($checklist->getId())) {
                $this->restClient->put('report/' . $report->getId() . '/checked', $checklist, [
                    'report-checklist', 'checklist-information',
                ]);
            } else {
                $this->restClient->post('report/' . $report->getId() . '/checked', $checklist, [
                    'report-checklist', 'checklist-information',
                ]);
            }

            /** @var Session $session */
            $session = $request->getSession();

            if (!$session->getFlashBag()->has('notice')) {
                // the duplicate notice is because the PDF view action doesn't actually refresh the page and therefore the original
                // 'saved' notice never gets rendered
                $this->addFlash('notice', 'Lodging checklist saved');
            }

            if ($buttonClicked->getName() == 'saveFurtherInformation') {
                return $this->redirect(
                    $this->generateUrl('admin_report_checklist', ['id' => $report->getId()]) . '#furtherInformation'
                );
            } else {
                if ($buttonClicked->getName() == 'submitAndContinue') {
                    $this->queueChecklistForSyncing($report->getId());
                    return $this->redirect($this->generateUrl('admin_report_checklist_submitted', ['id' => $report->getId()]));
                } else {
                    return $this->redirect($this->generateUrl('admin_report_checklist', ['id' => $report->getId()]) . '#');
                }
            }
        }

        $costBreakdown = null;

        if ($report->getProfDeputyCostsEstimateHowCharged() !== Report::PROF_DEPUTY_COSTS_TYPE_FIXED) {
            $costBreakdown = $report->generateActualSubmittedEstimateCosts();
        }

        $syncStatus = null;

        if ($checklist->getSynchronisationStatus()) {
            $syncStatus = match ($checklist->getSynchronisationStatus()) {
                SynchronisableInterface::SYNC_STATUS_QUEUED, SynchronisableInterface::SYNC_STATUS_IN_PROGRESS => 'Pending',
                SynchronisableInterface::SYNC_STATUS_PERMANENT_ERROR, SynchronisableInterface::SYNC_STATUS_TEMPORARY_ERROR => 'Failed',
                SynchronisableInterface::SYNC_STATUS_SUCCESS => 'Sent to Sirius',
            };
        }

        return [
            'report' => $report,
            'submittedEstimateCosts' => $costBreakdown,
            'form' => $form->createView(),
            'reviewForm' => $reviewForm->createView(),
            'checklist' => $checklist,
            'reviewChecklist' => $reviewChecklist,
            'previousReportData' => $report->getPreviousReportData(),
            'syncStatus' => $syncStatus,
        ];
    }

    #[Route(path: 'checklist-submitted', name: 'admin_report_checklist_submitted')]
    #[IsGranted(attribute: 'ROLE_ADMIN')]
    #[Template('@App/Admin/Client/Report/checklistSubmitted.html.twig')]
    public function checklistSubmittedAction(int $id): array
    {
        $report = $this->reportApi->getReport($id, ['report-checklist']);

        return [
            'report' => $report,
            'syncFeatureIsEnabled' => $this->isChecklistSyncEnabled(),
        ];
    }

    private function queueChecklistForSyncing(int $id): void
    {
        if (!$this->isChecklistSyncEnabled()) {
            return;
        }

        // reload report from db to ensure checklist is available
        $report = $this->reportApi->getReport($id, ['report-checklist']);

        $checklist = $report->getChecklist();
        if ($checklist === null) {
            throw new \DomainException('Cannot synchronise checklist for report as it does not have one');
        }

        $checklist->setSynchronisationStatus(SynchronisableInterface::SYNC_STATUS_QUEUED);
        $this->restClient->put('report/' . $report->getId() . '/checked', $report->getChecklist(), ['synchronisation']);
    }

    /**
     * Generate and return Checklist as Response object.
     */
    #[Route(path: 'checklist.pdf', name: 'admin_checklist_pdf')]
    #[IsGranted(attribute: 'ROLE_ADMIN')]
    public function checklistPDFViewAction(int $id, ReportSubmissionService $reportSubmissionService): Response
    {
        $report = $this->reportApi->getReport($id, array_merge(ReportApi::$reportGroupsAll, ['report-checklist', 'checklist-information', 'user']));

        if ($report->getEndDate() === null) {
            throw $this->createNotFoundException();
        }

        try {
            $pdfBinary = $reportSubmissionService->getChecklistPdfBinaryContent($report);

            if ($pdfBinary === false) {
                // could not access PDF generator endpoint
                throw $this->createNotFoundException();
            }
        } catch (Error) {
            // error thrown while rendering report to Twig template
            throw $this->createNotFoundException();
        }

        $response = new Response($pdfBinary);
        $response->headers->set('Content-Type', 'application/pdf');

        $attachmentName = sprintf(
            'DigiChecklist-%s_%s_%s.pdf',
            $report->getEndDate()->format('Y'),
            $report->getSubmitDate() instanceof \DateTime ? $report->getSubmitDate()->format('Y-m-d') : 'n-a-', // some old reports have no submission date
            $report->getClient()->getCaseNumber()
        );

        $response->headers->set('Content-Disposition', 'attachment; filename="' . $attachmentName . '"');

        // Send headers before outputting anything
        $response->sendHeaders();

        return $response;
    }

    /**
     * Generate and upload the PDF.
     */
    #[Route(path: 'regenerate-pdf', name: 'admin_regenerate_pdf', methods: ['GET'])]
    #[IsGranted(attribute: 'ROLE_SUPER_ADMIN')]
    #[Template('@App/Admin/ReportSubmission/regenerate-pdf.html.twig')]
    public function regeneratePDF(int $id, ReportSubmissionService $reportSubmissionService): array
    {
        $report = $this->reportApi->getReport($id, ReportApi::$reportGroupsAll);
        $reportSubmissionService->generateReportPdf($report, true);

        return [
            'reportId' => $id,
        ];
    }

    #[Route(path: 'preview-pdf', name: 'admin_preview_pdf', methods: ['GET'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function previewPdf(
        int $id,
        ReportSubmissionService $reportSubmissionService,
    ): Response {
        $report = $this->reportApi->getReport($id, ReportApi::$reportGroupsAll);

        $html = $reportSubmissionService->getPdfHtml($report);

        if ($html === false) {
            throw $this->createNotFoundException('Unable to generate report HTML.');
        }

        return new Response($html);
    }

    /**
     * @throws \Exception
     */
    #[Route(path: 'manage', name: 'admin_report_manage')]
    #[IsGranted(attribute: new Expression("is_granted('ROLE_ADMIN')"))]
    #[Template('@App/Admin/Client/Report/manage.html.twig')]
    public function manageAction(Request $request, string $id): RedirectResponse|array
    {
        $report = $this->reportApi->getReport(intval($id), ['report-checklist', 'action']);

        $formClass = ManageActiveReportType::class;
        if ($report->isSubmitted()) {
            $formClass = ManageSubmittedReportType::class;
        }

        $unsubmittedSectionsList = $report->getUnsubmittedSectionsList() ?? '';
        $unsubmittedSectionIds = array_map('trim', array_filter(explode(',', $unsubmittedSectionsList)));
        $reportMeta = $this->reportSectionService->getReportMetadata($report);
        $unsubmittedSections = [];

        foreach ($reportMeta->sections as $reportSection) {
            $sectionMeta = $this->reportSectionService->getSectionMetadata($reportMeta, $reportSection);
            if ($sectionMeta === null) {
                continue;
            }

            $present = in_array($reportSection->value, $unsubmittedSectionIds, true);

            $unsubmittedSections[] = new UnsubmittedSection($reportSection->value, $sectionMeta->texts->title, $present);
        }

        $report->setUnsubmittedSections($unsubmittedSections);

        $form = $this->formFactory->createNamed('manage_report', $formClass, $report, ['translation_domain' => 'admin-clients']);

        if (is_array($request->get('data'))) {
            $this->prepopulateWithPreviousChoices($request->get('data'), $form);
        }

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->setChoicesInSession($request, $form, $report);
            return $this->redirect($this->generateUrl('admin_report_manage_confirm', ['id' => $report->getId()]));
        }

        $closeReportForm = null;
        if ($report->isUnsubmitted()) {
            $closeReportForm = $this->createForm(CloseReportType::class);
            $closeReportForm->handleRequest($request);

            if ($closeReportForm->isSubmitted() && $closeReportForm->isValid()) {
                return $this->redirect($this->generateUrl('admin_report_manage_close_report_confirm', ['id' => $report->getId()]));
            }
        }

        return [
            'report' => $report,
            'form' => $form->createView(),
            'closeForm' => $closeReportForm?->createView(),
        ];
    }

    /**
     * @throws \Exception
     */
    private function prepopulateWithPreviousChoices(array $dataFromUrl, FormInterface $form): void
    {
        foreach (['type', 'dueDateChoice'] as $field) {
            $form->has($field) && array_key_exists($field, $dataFromUrl) && $form[$field]->setData($dataFromUrl[$field]);
        }

        foreach (['dueDateCustom', 'startDate', 'endDate'] as $field) {
            $form->has($field) && array_key_exists($field, $dataFromUrl) && $form[$field]->setData(new \DateTime($dataFromUrl[$field]));
        }

        if ($form->has('unsubmittedSections') && isset($dataFromUrl['unsubmittedSectionsList'])) {
            /** @var array<UnsubmittedSection> $unsubmittedSections */
            $unsubmittedSections = $form['unsubmittedSections']->getData();

            $unsubmitted = explode(',', (string) $dataFromUrl['unsubmittedSectionsList']);

            foreach ($unsubmittedSections as $section) {
                if (in_array($section->id, $unsubmitted)) {
                    $section->present = true;
                }
            }

            $form['unsubmittedSections']->setData($unsubmittedSections);
        }
    }

    /**
     * @throws \Exception
     */
    private function setChoicesInSession(Request $request, FormInterface $form, Report $report): void
    {
        $customDueDate = $form['dueDateCustom']->getData();
        $startDate = isset($form['startDate']) ? $form['startDate']->getData()->format('Y-m-d') : null;
        $endDate = isset($form['endDate']) ? $form['endDate']->getData()->format('Y-m-d') : null;

        $unsubmittedSectionsList = null;
        if ($form->has('unsubmittedSections')) {
            /** @var array<UnsubmittedSection> $unsubmittedSections */
            $unsubmittedSections = $form['unsubmittedSections']->getData();

            $unsubmittedSectionsList = implode(
                ',',
                array_map(
                    fn (UnsubmittedSection $unsubmittedSection) => $unsubmittedSection->id,
                    array_filter($unsubmittedSections, fn (UnsubmittedSection $unsubmittedSection) => $unsubmittedSection->present)
                )
            );
        }

        $request->getSession()->set('report-management-changes', [
            'dueDate' => $this->determineNewDueDateFromForm($report, $form)->format('Y-m-d'),
            'dueDateChoice' => $form['dueDateChoice']->getData(),
            'dueDateCustom' => $customDueDate instanceof \DateTime ? $customDueDate->format('Y-m-d') : null,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'unsubmittedSectionsList' => $unsubmittedSectionsList,
        ]);
    }

    /**
     * @throws \Exception
     */
    private function determineNewDueDateFromForm(Report $report, FormInterface $form): \DateTime
    {
        $dueDate = $report->getDueDate();
        $endDate = $report->getEndDate();
        if ($dueDate === null || $endDate === null) {
            throw new \DomainException('cannot determine new due date as due date or end date is null');
        }

        /** @var null|string|int $dueDateChoice */
        $dueDateChoice = $form['dueDateChoice']->getData();

        if (!empty($dueDateChoice) && preg_match('/^\d+$/', "$dueDateChoice")) {
            $dueDate = new \DateTime();
            $dueDate->modify("+$dueDateChoice weeks");
        } elseif ($dueDateChoice == 'custom') {
            /** @var ?\DateTime $dueDateCustom */
            $dueDateCustom = $form['dueDateCustom']->getData();

            if (!is_null($dueDateCustom)) {
                $dueDate = $dueDateCustom;
            }
        }

        if ($dueDateChoice === null && $dueDate < $endDate) {
            $dueDate = clone $endDate;
            if ($report->isLayReport()) {
                $dueDate = $dueDate->add(new \DateInterval('P21D'));
            } else {
                $dueDate = $dueDate->add(new \DateInterval('P56D'));
            }
        }

        return $dueDate;
    }

    /**
     * @throws \Exception
     */
    #[Route(path: 'manage-confirm', name: 'admin_report_manage_confirm')]
    #[IsGranted(attribute: new Expression("is_granted('ROLE_ADMIN')"))]
    #[Template('@App/Admin/Client/Report/manageConfirm.html.twig')]
    public function manageConfirmAction(Request $request, $id): RedirectResponse|array
    {
        $report = $this->reportApi->getReport(intval($id), ['report-checklist', 'action']);

        /** @var ?array $sessionData */
        $sessionData = $request->getSession()->get('report-management-changes');
        if ($sessionData === null || !$this->sufficientDataInSession($sessionData)) {
            return $this->redirect($this->generateUrl('admin_report_manage', ['id' => $report->getId()]));
        }

        $form = $this->createForm(ManageReportConfirmType::class, $report);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->has('confirm') && $form['confirm']->getData() === 'no') {
                // User decided not to update.
                return $this->redirect($this->generateUrl('admin_client_details', ['id' => $report->getClient()->getId()]));
            }

            $this->populateReportFromSession($report, new ValidatingArray($sessionData));
            $this->restClient->put('report/' . $report->getId(), $report, ['report_type', 'report_due_date', ...($report->isSubmitted() ? [] : ['startEndDates'])]);

            if ($form->has('confirm') && $form['confirm']->getData() === 'yes' && $report->isSubmitted()) {
                /** @var User $user */
                $user = $this->getUser();

                $this->reportApi->unsubmit(
                    $report,
                    $user,
                    AuditEvents::TRIGGER_UNSUBMIT_REPORT
                );
                $this->upsertChecklistInformation($report);
                $this->addFlash('notice', 'Report marked as incomplete');
            }

            $request->getSession()->remove('report-management-changes');

            return $this->redirect($this->generateUrl('admin_client_details', ['id' => $report->getClient()->getId()]));
        }

        return [
            'report' => $report,
            'form' => $form->createView(),
            'submitted' => $sessionData,
        ];
    }

    private function sufficientDataInSession(array $sessionData): bool
    {
        return
            array_key_exists('dueDateChoice', $sessionData)
            && array_key_exists('dueDateCustom', $sessionData)
            && array_key_exists('startDate', $sessionData)
            && array_key_exists('endDate', $sessionData)
            && array_key_exists('unsubmittedSectionsList', $sessionData);
    }

    /**
     * @throws \Exception
     */
    private function populateReportFromSession(Report $report, ValidatingArray $sessionData): void
    {
        $report->setUnsubmittedSectionsList($sessionData->getStringOrNull('unsubmittedSectionsList'));

        $reportType = $sessionData->getStringOrNull('type');
        if ($reportType !== null) {
            $report->setType($reportType);
        }

        foreach (['dueDate', 'startDate', 'endDate'] as $field) {
            $fieldValue = $sessionData->getStringOrNull($field);
            if ($fieldValue !== null) {
                $setter = sprintf('set%s', ucfirst($field));
                $report->{$setter}(new \DateTime($fieldValue));
            }
        }
    }

    /**
     * @throws \Exception
     */
    #[Route(path: 'manage-close-report-confirm', name: 'admin_report_manage_close_report_confirm')]
    #[IsGranted(attribute: new Expression("is_granted('ROLE_ADMIN')"))]
    #[Template('@App/Admin/Client/Report/manageCloseReportConfirm.html.twig')]
    public function manageCloseReportConfirmAction(Request $request, string $id): RedirectResponse|array
    {
        $form = $this->createForm(CloseReportConfirmType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $report = $this->reportApi->getReport(intval($id));
            $report->setSubmitted(true);
            $report->setUnSubmitDate(null);
            $this->restClient->put('report/' . $id, $report, ['submitted', 'unsubmit_date']);

            return $this->redirect($this->generateUrl('admin_client_details', ['id' => $report->getClient()->getId()]));
        }

        return [
            'form' => $form->createView(),
        ];
    }

    private function upsertChecklistInformation(Report $report): void
    {
        $content = $this
            ->render('@App/Admin/Client/Report/Formatted/unsubmit_information.html.twig', ['report' => $report])
            ->getContent();

        $checklist = $report->getChecklist();
        $checklist = empty($checklist) ? new Checklist($report) : $checklist;
        if ($content) {
            $checklist->setFurtherInformationReceived($content);
        }

        $httpMethod = empty($checklist->getId()) ? 'post' : 'put';
        $this->restClient->{$httpMethod}('report/' . $report->getId() . '/checked', $checklist, [
            'report-checklist', 'checklist-information',
        ]);
    }

    private function isChecklistSyncEnabled(): bool
    {
        return $this->parameterStore->getFeatureFlag(ParameterStoreService::FLAG_CHECKLIST_SYNC) === '1';
    }

    #[Route(path: 'summary', name: 'admin_report_view_summary')]
    #[IsGranted(attribute: new Expression("is_granted('ROLE_ADMIN')"))]
    #[Template('@App/Admin/Client/Report/summary.html.twig')]
    public function viewSummary(Request $request, string $id): array|RedirectResponse
    {
        $reportId = (int)$id;
        $report = $this->reportApi->getReport($reportId, ReportApi::$reportGroupsAll);

        // check status
        $status = $report->getStatus();

        $backLink = $this->generateUrl('admin_client_details', ['id' => $report->getClient()->getId()]);

        if (!$report->isSubmitted()) {
            // Redirect back to client overview if report is not submitted
            return $this->redirectToRoute('admin_client_details', ['id' => $report->getClient()->getId()]);
        }

        $sections = [];
        foreach ($this->reportSectionService->getReportMetadata($report)->sections->getIterator() as $section) {
            $sections[] = new Section($report, $section);
        }

        return [
            'report' => $report,
            'sections' => $sections,
            'reportStatus' => $status,
            'backLink' => $backLink,
        ];
    }

    /**
     * @throws ValidationException
     */
    #[Route(path: 'restore', name: 'admin_report_restore', methods: ['GET', 'POST'])]
    #[Template('@App/Admin/Client/Report/restore.html.twig')]
    #[IsGranted(attribute: new Expression("is_granted('ROLE_ADMIN')"))]
    public function restoreAction(Request $request, int $id): array|RedirectResponse
    {
        $clientId = $request->query->getInt(ReportRestoreType::CLIENT_ID);
        $form = $this->createRenderableForm(
            ReportRestoreType::class,
            // keep the client ID in the action so the cancel link still works if a POST is re-rendered
            $this->generateUrl('admin_report_restore', ['id' => $id, ReportRestoreType::CLIENT_ID => $clientId]),
            new ReportRestoreTypeParameter($this->generateUrl('admin_client_details', ['id' => $clientId])),
            [
                ReportRestoreType::RESTORE_FROM_REPORT_ID => $request->query->getString(ReportRestoreType::RESTORE_FROM_REPORT_ID),
                ReportRestoreType::CLIENT_ID => (string)$clientId
            ]
        );
        // read after handleRequest() so a POST uses the submitted hidden field rather than the (absent) query param
        $submitted = $form->handleRequest($request);
        $restoreFromReportId = intval($form->getStringOrThrow(ReportRestoreType::RESTORE_FROM_REPORT_ID));

        if ($submitted) {
            // "Confirm" was clicked
            $requestBody = new ReportReplacement($id, $restoreFromReportId);

            $restoreResponse = $this->reportService->restoreReport($requestBody);

            if ($restoreResponse->error === null) {
                $this->addFlash(
                    'notice',
                    $this->translator->trans('opg.admin.report.restore.success', [], 'twig-components')
                );
            } else {
                $this->addFlash(
                    'error',
                    $this->translator->trans('opg.admin.report.restore.failure', [], 'twig-components')
                );
            }

            // redirect back to client
            $redirectUrl = $this->generateUrl(
                'admin_client_details',
                ['id' => $form->getStringOrThrow(ReportRestoreType::CLIENT_ID)]
            );

            return $this->redirect($redirectUrl);
        }

        return [
            'restoreFromReport' => $this->reportApi->getReport($restoreFromReportId, ['report-with-court-orders', 'court-order-basic']),
            'form' => $form->render()
        ];
    }
}
