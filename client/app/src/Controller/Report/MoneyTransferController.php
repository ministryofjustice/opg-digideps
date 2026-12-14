<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Controller\Report;

use OPG\Digideps\Frontend\Controller\AbstractController;
use OPG\Digideps\Frontend\Entity\Report\MoneyTransfer;
use OPG\Digideps\Frontend\Entity\Report\Status;
use OPG\Digideps\Frontend\Form\AddAnotherThingType;
use OPG\Digideps\Frontend\Form\ConfirmDeleteType;
use OPG\Digideps\Frontend\Form\Report\MoneyTransferType;
use OPG\Digideps\Frontend\Form\YesNoType;
use OPG\Digideps\Frontend\Service\Client\Internal\ReportApi;
use OPG\Digideps\Frontend\Service\Client\RestClient;
use OPG\Digideps\Frontend\Service\StepRedirector;
use OPG\Digideps\Common\Validating\ValidatingForm;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class MoneyTransferController extends AbstractController
{
    private static array $jmsGroups = [
        'account',
        'money-transfers',
        'money-transfers-state',
    ];

    public function __construct(
        private readonly RestClient $restClient,
        private readonly ReportApi $reportApi,
        private readonly StepRedirector $stepRedirector,
    ) {
    }

    #[Route(path: '/report/{reportId}/money-transfers', name: 'money_transfers')]
    #[Template('@App/Report/MoneyTransfer/start.html.twig')]
    public function startAction(int $reportId): Response|RedirectResponse|array
    {
        $report = $this->reportApi->getReportIfNotSubmitted($reportId, self::$jmsGroups);
        if (!$report->enoughBankAccountForTransfers()) {
            return $this->render('@App/Report/MoneyTransfer/error.html.twig', [
                'error' => 'atLeastTwoBankAccounts',
                'report' => $report,
            ]);
        }

        $status = $report->getStatus()->getMoneyTransfersState();
        if ($status['state'] != Status::STATE_NOT_STARTED) {
            return $this->redirectToRoute('money_transfers_summary', ['reportId' => $reportId]);
        }

        return [
            'report' => $report,
        ];
    }

    #[Route(path: '/report/{reportId}/money-transfers/exist', name: 'money_transfers_exist')]
    #[Template('@App/Report/MoneyTransfer/exist.html.twig')]
    public function existAction(Request $request, int $reportId): RedirectResponse|array
    {
        $report = $this->reportApi->getReportIfNotSubmitted($reportId, self::$jmsGroups);
        $form = $this->createForm(YesNoType::class, $report, [
            'field' => 'noTransfersToAdd',
            'translation_domain' => 'report-money-transfer',
            'choices' => ['Yes' => 0, 'No' => 1],
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            switch ($report->getNoTransfersToAdd()) {
                case 0:
                    return $this->redirectToRoute('money_transfers_step', ['reportId' => $reportId, 'step' => 1]);
                case 1:
                    $this->restClient->put("report/$reportId", $report, ['money-transfers-no-transfers']);

                    return $this->redirectToRoute('money_transfers_summary', ['reportId' => $reportId]);
            }
        }

        $backLink = $this->generateUrl('money_transfers', ['reportId' => $reportId]);
        if ($request->query->getString('from', $request->getPayload()->getString('from')) == 'summary') {
            $backLink = $this->generateUrl('money_transfers_summary', ['reportId' => $reportId]);
        }

        return [
            'backLink' => $backLink,
            'form' => $form->createView(),
            'report' => $report,
        ];
    }

    #[Route(path: '/report/{reportId}/money-transfers/step{step}/{transferId}', name: 'money_transfers_step')]
    #[Template('@App/Report/MoneyTransfer/step.html.twig')]
    public function stepAction(Request $request, int $reportId, int $step, ?int $transferId = null): RedirectResponse|array
    {
        $totalSteps = 1;
        if ($step < 1 || $step > $totalSteps) {
            return $this->redirectToRoute('money_transfers_summary', ['reportId' => $reportId]);
        }

        // common vars and data
        /** @var array $dataFromUrl */
        $dataFromUrl = $request->get('data') ?: [];
        $stepUrlData = $dataFromUrl;
        $report = $this->reportApi->getReportIfNotSubmitted($reportId, self::$jmsGroups);

        $fromPage = $request->query->getString('from', $request->getPayload()->getString('from'));

        $stepRedirector = $this->stepRedirector
            ->setRoutes('money_transfers', 'money_transfers_step', 'money_transfers_summary')
            ->setFromPage($fromPage)
            ->setCurrentStep($step)->setTotalSteps($totalSteps)
            ->setRouteBaseParams(['reportId' => $reportId, 'transferId' => $transferId]);

        $inEditMode = !is_null($transferId);

        // create (add mode) or load transaction (edit mode)
        if ($inEditMode) {
            $transfer = $report->getMoneyTransferWithId($transferId);

            if (is_null($transfer)) {
                throw $this->createNotFoundException('Transfer not found');
            }

            $transfer->setAccountFromId($transfer->getAccountFrom()->getId());
            $transfer->setAccountToId($transfer->getAccountTo()->getId());
        } else {
            $transfer = new MoneyTransfer();
        }

        // add URL-data into model
        if (isset($dataFromUrl['from-id']) && isset($dataFromUrl['to-id']) && is_numeric($dataFromUrl['from-id'])
            && is_numeric($dataFromUrl['to-id'])) {
            $fromAccount = $report->getBankAccountById((int) $dataFromUrl['from-id']);
            $toAccount = $report->getBankAccountById((int) $dataFromUrl['to-id']);

            if ($fromAccount === null || $toAccount === null) {
                throw $this->createNotFoundException('Bank account not found');
            }

            $transfer->setAccountFromId($fromAccount->getId());
            $transfer->setAccountFrom($fromAccount);
            $transfer->setAccountToId($toAccount->getId());
            $transfer->setAccountTo($toAccount);
        }



        $stepRedirector->setStepUrlAdditionalParams([
            'data' => $dataFromUrl,
        ]);

        // create and handle form
        $form = $this->createForm(MoneyTransferType::class, $transfer, ['banks' => $report->getBankAccounts()]);

        if (!$inEditMode) {
            $form->add('addAnother', AddAnotherThingType::class);
        }

        $form->handleRequest($request);

        /** @var SubmitButton $submitBtn */
        $submitBtn = $form->get('save');

        if ($submitBtn->isClicked() && $form->isSubmitted() && $form->isValid()) {
            // decide what data in the partial form needs to be passed to next step

            $stepUrlData['from-id'] = $transfer->getAccountFromId();
            $stepUrlData['to-id'] = $transfer->getAccountToId();

            // edit
            if ($inEditMode) {
                $this->addFlash(
                    'notice',
                    'Entry edited'
                );

                $this->restClient->put('/report/' . $reportId . '/money-transfers/' . $transferId, $transfer, ['money-transfers']);

                return $this->redirectToRoute('money_transfers_summary', ['reportId' => $reportId]);
            }

            // add
            $this->restClient->post('/report/' . $reportId . '/money-transfers', $transfer, ['money-transfers']);

            $validatingForm = new ValidatingForm($form);
            $addAnother = $validatingForm->getStringOrNull('addAnother');
            if ($addAnother === 'yes') {
                return $this->redirectToRoute('money_transfers_step', ['reportId' => $reportId, 'from' => 'another', 'step' => 1]);
            }

            return $this->redirectToRoute('money_transfers_summary', ['reportId' => $reportId]);
        }

        return [
            'transfer' => $transfer,
            'report' => $report,
            'step' => $step,
            'reportStatus' => $report->getStatus(),
            'form' => $form->createView(),
            'backLink' => $stepRedirector->getBackLink(),
            'skipLink' => null,
            'page' => ($inEditMode ? 'editPage' : 'addPage'),
        ];
    }

    #[Route(path: '/report/{reportId}/money-transfers/summary', name: 'money_transfers_summary')]
    #[Template('@App/Report/MoneyTransfer/summary.html.twig')]
    public function summaryAction(int $reportId): RedirectResponse|array
    {
        $report = $this->reportApi->getReportIfNotSubmitted($reportId, self::$jmsGroups);

        $status = $report->getStatus()->getMoneyTransfersState();
        if ($status['state'] == Status::STATE_NOT_STARTED) {
            return $this->redirect($this->generateUrl('money_transfers', ['reportId' => $reportId]));
        }

        return [
            'report' => $report,
            'moneyTransfers' => $report->getMoneyTransfers()
        ];
    }

    #[Route(path: '/report/{reportId}/money-transfers/{transferId}/delete', name: 'money_transfers_delete')]
    #[Template('@App/Common/confirmDelete.html.twig')]
    public function deleteAction(Request $request, int $reportId, int $transferId): RedirectResponse|array
    {
        $report = $this->reportApi->getReportIfNotSubmitted($reportId, self::$jmsGroups);

        $form = $this->createForm(ConfirmDeleteType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->restClient->delete("/report/$reportId/money-transfers/$transferId");

            $this->addFlash(
                'notice',
                'Money transfer deleted'
            );

            return $this->redirect($this->generateUrl('money_transfers_summary', ['reportId' => $reportId]));
        }

        $transfer = $report->getMoneyTransferWithId($transferId);

        if (is_null($transfer)) {
            throw $this->createNotFoundException('Transfer not found');
        }

        return [
            'translationDomain' => 'report-money-transfer',
            'report' => $report,
            'form' => $form->createView(),
            'summary' => [
                ['label' => 'deletePage.summary.accountFrom', 'value' => $transfer->getAccountFrom()->getNameOneLine()],
                ['label' => 'deletePage.summary.accountTo', 'value' => $transfer->getAccountTo()->getNameOneLine()],
                ['label' => 'deletePage.summary.amount', 'value' => $transfer->getAmount(), 'format' => 'money'],
                ['label' => 'deletePage.summary.description', 'value' => $transfer->getDescription()],
            ],
            'backLink' => $this->generateUrl('money_transfers_summary', ['reportId' => $reportId]),
        ];
    }

    protected function getSectionId(): string
    {
        return 'moneyTransfers';
    }
}
