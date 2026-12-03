<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Report;

use OPG\Digideps\Common\Validating\ValidatingArray;

final readonly class ReportRestoreResponse implements \JsonSerializable
{
    public function __construct(
        public ?string $error = null
    ) {
    }

    public function jsonSerialize(): array
    {
        return ['error' => $this->error];
    }

    public static function jsonDeserialize(string $json): ReportRestoreResponse
    {
        $data = new ValidatingArray((array)json_decode($json, true));
        return new ReportRestoreResponse($data->getStringOrNull('error'));
    }
}
