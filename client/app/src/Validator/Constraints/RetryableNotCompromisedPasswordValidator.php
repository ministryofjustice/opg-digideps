<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Validator\Constraints;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Constraints\NotCompromisedPasswordValidator;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class RetryableNotCompromisedPasswordValidator extends NotCompromisedPasswordValidator
{
    public function __construct(
        ?HttpClientInterface $httpClient = null,
        string $charset = 'UTF-8',
        bool $enabled = true,
        ?string $endpoint = null,
        private readonly string $serviceUnavailableMessage = 'user.password.breachCheckUnavailable',
    ) {
        parent::__construct($httpClient, $charset, $enabled, $endpoint);
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        try {
            parent::validate($value, $constraint);
        } catch (ExceptionInterface $exception) {
            if (!$constraint instanceof NotCompromisedPassword || $constraint->skipOnError) {
                return;
            }

            $this->context
                ->buildViolation($this->serviceUnavailableMessage)
                ->setCause($exception)
                ->addViolation();
        }
    }
}
