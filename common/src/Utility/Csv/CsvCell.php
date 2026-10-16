<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Utility\Csv;

abstract readonly class CsvCell implements \Stringable
{
    public function asStringCell(): StringCell
    {
        return new StringCell("{$this}");
    }
}
