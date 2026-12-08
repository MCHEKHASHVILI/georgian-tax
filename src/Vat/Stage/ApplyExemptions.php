<?php

declare(strict_types=1);

namespace GeorgianTax\Vat\Stage;

use Closure;
use Mchekhashvili\TaxLegislation\Engine\Stage\FirstMatch;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use GeorgianTax\Vat\Exemption\Exemption;
use GeorgianTax\Vat\Supply;

/**
 * Art. 170–173. First match wins; with-credit exemptions are listed before without-credit ones.
 * A forced sale skips them all: 161¹.3.ბ sets aside 170–172 and every other exemption of the Code.
 */
final class ApplyExemptions extends FirstMatch implements Stage
{
    protected function ask(object $handler, object $subject): ?Outcome
    {
        /** @var Exemption $handler */
        return $handler->exempts($subject);
    }

    public function handle(object $subject, Closure $next): Outcome
    {
        /** @var Supply $subject */
        return $subject->forcedSale() !== null ? $next($subject) : parent::handle($subject, $next);
    }
}
