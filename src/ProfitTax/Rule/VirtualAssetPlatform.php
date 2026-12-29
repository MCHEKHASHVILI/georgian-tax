<?php

declare(strict_types=1);

namespace GeorgianTax\ProfitTax\Rule;

use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use Mchekhashvili\TaxLegislation\Law\Article;
use GeorgianTax\ProfitTax\Outflow;
use GeorgianTax\ProfitTax\OutflowKind;

/**
 * A convertible virtual asset trading platform (23².1.ა) and the broker related to it (23².1.ბ) pay
 * 5% on the distribution of the profit of administering the platform or of the brokerage 23² permits,
 * and on the 97.1.ბ–დ outflows of that activity (23².3–4), grossed up by 0.95 (23².5); its dividends
 * are free of withholding at the partner's end (23².2). From 1 February 2027 (Law №1975-VIმს-XIმპ):
 * before then, or with no 23².4 in force on the day, such a company is taxed as any other (98.1).
 * Representation over the limit (97.1.დ) is RepresentationOverLimit's, at the same rate.
 */
#[Article('23².4', 'Convertible virtual asset trading platform')]
final class VirtualAssetPlatform implements Rule
{
    public function assess(Outflow $o): ?Outcome
    {
        return $o->kind !== OutflowKind::Representation && ($article = $o->virtualAssetRate()) !== null
            ? $o->taxed($this, $article, notes: [Outflow::VIRTUAL_ASSET_NOTE])
            : null;
    }
}
