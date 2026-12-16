<?php

namespace Jgroup\BankID\Data;

use Jgroup\BankID\Enums\UserVisibleDataFormat;

/**
 * Have the user sign a text, and optionally data that is not shown (such as a document's hash).
 *
 * @phpstan-import-type Requirement from OrderRequest
 * @phpstan-import-type Web from OrderRequest
 * @phpstan-import-type App from OrderRequest
 */
final readonly class SignRequest extends OrderRequest
{
    /**
     * @param  Requirement|null  $requirement
     * @param  Web|null  $web
     * @param  App|null  $app
     */
    public function __construct(
        string $endUserIp,
        string $userVisibleData,
        ?UserVisibleDataFormat $userVisibleDataFormat = null,
        ?string $userNonVisibleData = null,
        ?array $requirement = null,
        ?string $returnUrl = null,
        bool $returnRisk = false,
        ?array $web = null,
        ?array $app = null,
    ) {
        parent::__construct($endUserIp, $userVisibleData, $userVisibleDataFormat, $userNonVisibleData, $requirement, $returnUrl, $returnRisk, $web, $app);
    }
}
