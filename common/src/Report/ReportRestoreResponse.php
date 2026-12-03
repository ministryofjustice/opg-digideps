<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Report;

use OPG\Digideps\Common\Validating\ValidatingArray;

final readonly class ReportRestoreResponse implements \JsonSerializable
{
    public bool $success;

    public function __construct(
        private ?string $error = null
    ) {
        $this->success = $error === null;
    }

    public function jsonSerialize(): array
    {
        return ['error' => $this->error, 'success' => $this->success];
    }

    public static function jsonDeserialize(string $json): ReportRestoreResponse
    {
        $data = new ValidatingArray((array)json_decode($json, true));
        $error = $data->getStringOrNull('error');
        return new ReportRestoreResponse($error);
    }
}
