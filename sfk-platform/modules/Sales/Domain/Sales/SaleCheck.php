<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Sales;

/** One save check of a sale on a job (SaleChecks; legacy Customine 06 page 2 「二重売上防止/売上制限」). */
enum SaleCheck
{
    /** BR-SA-02: the job is fully sold (売上残数量 = 0). */
    case FullySold;

    /** BR-SA-03: 売上数量 more than 売上残数量. */
    case QuantityOverRemaining;

    /** BR-SA-04: 売上金額 of all the job's sales more than its planned 売上金額. */
    case AmountOverPlanned;
}
