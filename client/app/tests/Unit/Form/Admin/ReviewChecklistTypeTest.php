<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Form\Admin;

use OPG\Digideps\Frontend\Entity\Report\Report;
use OPG\Digideps\Frontend\Entity\Report\ReviewChecklist;
use OPG\Digideps\Frontend\Form\Admin\ReviewChecklistType;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Validator\Validation;

#[AllowMockObjectsWithoutExpectations]
class ReviewChecklistTypeTest extends TypeTestCase
{
    protected function getExtensions(): array
    {
        return [
            new ValidatorExtension(
                Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()
            ),
        ];
    }

    #[DataProvider('submissionProvider')]
    public function testSubmission(?string $decision, ?string $explanation, array $expectedErrors): void
    {
        $form = $this->factory->create(ReviewChecklistType::class, new ReviewChecklist(new Report()));
        $form->submit([
            'answers' => [
                'fullBankStatementsExist' => 'yes',
                'anyLodgingConcerns' => 'no',
                'spendingAcceptable' => 'yes',
                'expensesReasonable' => 'na',
                'giftingReasonable' => 'yes',
                'debtManageable' => 'yes',
                'anySpendingConcerns' => 'no',
                'needReferral' => 'no',
                'decisionExplanation' => $explanation,
            ],
            'decision' => $decision,
            'submit' => '',
        ]);

        self::assertSame($expectedErrors === [], $form->isValid());
        self::assertCount(isset($expectedErrors['decision']) ? 1 : 0, $form->get('decision')->getErrors());
        self::assertCount(isset($expectedErrors['explanation']) ? 1 : 0, $form->get('answers')->get('decisionExplanation')->getErrors());

        foreach ($expectedErrors as $field => $message) {
            $errors = $field === 'decision'
                ? $form->get('decision')->getErrors()
                : $form->get('answers')->get('decisionExplanation')->getErrors();

            /** @var FormError $actualError */
            $actualError = $errors->current();

            self::assertSame($message, $actualError->getMessage());
        }
    }

    public static function submissionProvider(): array
    {
        return [
            'both missing' => [null, null, [
                'decision' => 'checklist.finalDecision.notBlank',
                'explanation' => 'checklist.finalDecisionExplanation.notBlank',
            ]],
            'decision missing' => [null, 'Reason', ['decision' => 'checklist.finalDecision.notBlank']],
            'explanation missing' => ['satisfied', '', ['explanation' => 'checklist.finalDecisionExplanation.notBlank']],
            'explanation whitespace' => ['satisfied', '   ', ['explanation' => 'checklist.finalDecisionExplanation.notBlank']],
            'satisfied' => ['satisfied', 'Reason', []],
            'further casework' => ['further-casework-required', 'Reason', []],
            'escalate' => ['escalate', 'Reason', []],
        ];
    }

    public function testSaveProgressWithoutAnswers(): void
    {
        $form = $this->factory->create(ReviewChecklistType::class, new ReviewChecklist(new Report()));
        $form->submit(['save' => '']);

        self::assertTrue($form->isValid());
    }

    public function testOtherQuestionsAreStillRequiredOnSubmission(): void
    {
        $form = $this->factory->create(ReviewChecklistType::class, new ReviewChecklist(new Report()));
        $form->submit([
            'decision' => 'satisfied',
            'answers' => ['decisionExplanation' => 'Reason'],
            'submit' => '',
        ]);

        self::assertFalse($form->isValid());
        self::assertCount(8, $form->getErrors(true));
        self::assertCount(0, $form->get('decision')->getErrors());
        self::assertCount(0, $form->get('answers')->get('decisionExplanation')->getErrors());
    }
}
