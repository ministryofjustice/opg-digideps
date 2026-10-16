<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Steps\Organisation;

use OPG\Digideps\Backend\Ingest\Sequence\After;
use OPG\Digideps\Backend\Ingest\SqlStep;
use OPG\Digideps\Backend\Ingest\Steps\Csv\ReadPaProCsvStep;

#[After(ReadPaProCsvStep::class)]
final readonly class CreateSiriusOrganisationsStep extends SqlStep
{
    private const string DOMAIN_REGEX = '/^(?:(?!-)(?:xn--|_)?[a-z0-9-]{0,61}[a-z0-9]\.)*(?:xn--)?(?:[a-z0-9][a-z0-9\-]{0,60}|[a-z0-9-]{1,30}\.[a-z]{2,})$/';

    private function deriveBlacklist(array $unvalidated): string
    {
        $blacklist = [];
        if (!empty($unvalidated)) {
            foreach ($unvalidated as $domain) {
                if (is_string($domain) && preg_match(self::DOMAIN_REGEX, $domain)) {
                    $blacklist[] = "'{$domain}'";
                } else {
                    throw new \DomainException("Parameter 'shared_email_domains' must only contain valid domains");
                }
            }
        } else {
            throw new \DomainException("Parameter 'shared_email_domains' must be a non empty array");
        }

        $blacklist = implode(',', $blacklist);
        return "({$blacklist})";
    }

    /**
     * @return array<string>
     */
    protected function getSql(): array
    {
        $blacklist = $this->deriveBlacklist($this->ingestParameters->sharedEmailDomains);
        return [
            'DELETE FROM staging.sirius_organisation WHERE TRUE',
            "
                INSERT INTO staging.sirius_organisation (domain, name)
                SELECT
                    o.domain,
                    COALESCE((ARRAY_AGG(o.name) FILTER(WHERE o.name <> ''))[1], '')
                FROM (
                    SELECT
                        LOWER(CASE
                            WHEN SUBSTRING(spi.deputy_email from '@(.*)$') IN {$blacklist} THEN spi.deputy_email
                            ELSE SUBSTRING(spi.deputy_email from '@(.*)$')
                        END) AS domain,
                        spi.deputy_organisation AS name
                    FROM staging.pa_pro_ingest spi
                ) o
                WHERE COALESCE(o.domain, '') <> ''
                -- Alternate version skipping organisations with blacklisted domains altogether
                -- FROM (
                --     SELECT
                --         LOWER(substring(spi.deputy_email from '@(.*)$')) AS domain,
                --         spi.deputy_organisation AS name
                --     FROM staging.pa_pro_ingest spi
                -- ) o
                -- WHERE COALESCE(o.domain, '') <> ''
                -- AND o.domain NOT IN {$blacklist}
                GROUP BY o.domain
            "
        ];
    }
}
