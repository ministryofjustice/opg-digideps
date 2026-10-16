<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest;

use OPG\Digideps\Common\Validating\ValidatingArray;
use OPG\Digideps\Common\Validating\ValidationException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

final readonly class IngestParameters
{
    /**
     * @var array<string> $sharedEmailDomains
     */
    public array $sharedEmailDomains;

    public function __construct(
        public string $layCsvPath,
        public string $paProCsvPath,
        public string $orderCsvPath,
        public bool $doAnonymise,
        string ...$sharedEmailDomains,
    ) {
        $this->sharedEmailDomains = $sharedEmailDomains;
    }

    public static function fromParameterBag(ParameterBagInterface $parameterBag): IngestParameters
    {
        $validatingArray = new ValidatingArray(array_map(fn (string $key): mixed => $parameterBag->get($key), [
            'shared_email_domains',
            'workspace',
            'court_order_report_csv_filename',
            'lay_report_csv_filename',
            'pa_pro_report_csv_filename'
        ]));
        return new IngestParameters(
            $validatingArray->getStringOrThrow('lay_report_csv_filename'),
            $validatingArray->getStringOrThrow('pa_pro_report_csv_filename'),
            $validatingArray->getStringOrThrow('court_order_report_csv_filename'),
            $validatingArray->getStringOrThrow('workspace') !== 'production',
            ...array_map(
                fn (mixed $value): string => is_string($value) ? $value : throw new ValidationException('shared_email_domains[]', 'string', $value),
                $validatingArray->getArrayOrThrow('shared_email_domains')
            )
        );
    }
}
