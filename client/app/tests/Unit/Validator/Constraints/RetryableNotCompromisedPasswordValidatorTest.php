<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Validator\Constraints;

use OPG\Digideps\Frontend\Validator\Constraints\RetryableNotCompromisedPasswordValidator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class RetryableNotCompromisedPasswordValidatorTest extends TestCase
{
    private ExecutionContextInterface&MockObject $context;
    private ConstraintViolationBuilderInterface&MockObject $violationBuilder;

    public function setUp(): void
    {
        $this->context = $this->createMock(ExecutionContextInterface::class);
        $this->violationBuilder = $this->createMock(ConstraintViolationBuilderInterface::class);
    }

    public function testAddsRetryableViolationWhenRemoteCheckFails(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->expects(self::once())
            ->method('getContent')
            ->willThrowException(new TimeoutException('timeout'));

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::once())
            ->method('request')
            ->willReturn($response);

        $this->context->expects(self::once())
            ->method('buildViolation')
            ->with('user.password.breachCheckUnavailable')
            ->willReturn($this->violationBuilder);

        $this->violationBuilder->expects(self::once())
            ->method('setCause')
            ->with(self::isInstanceOf(TimeoutException::class))
            ->willReturnSelf();

        $this->violationBuilder->expects(self::once())
            ->method('addViolation');

        $validator = new RetryableNotCompromisedPasswordValidator($httpClient);
        $validator->initialize($this->context);
        $validator->validate('Password123456', new NotCompromisedPassword());
    }
}
