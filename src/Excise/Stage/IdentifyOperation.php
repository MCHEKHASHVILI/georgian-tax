<?php

declare(strict_types=1);

namespace GeorgianTax\Excise\Stage;

use Closure;
use GeorgianTax\Domain\Event\AcquireForMaturing;
use GeorgianTax\Domain\Event\Import;
use GeorgianTax\Domain\Event\Pay;
use GeorgianTax\Domain\Event\TemporaryAdmission;
use GeorgianTax\Domain\Goods\Commodity;
use GeorgianTax\Domain\Party\Status;
use Mchekhashvili\TaxLegislation\Engine\Outcome\Outcome;
use GeorgianTax\Excise\Duty;
use GeorgianTax\Excise\Operation;
use GeorgianTax\Excise\Rate\Calls;
use Mchekhashvili\TaxLegislation\Law\Article;
use Mchekhashvili\TaxLegislation\Law\Citation;

/**
 * Who pays excise and on what (Art. 182–187). Excise is charged once, at the start of the chain:
 * the producer's supply, the import, the export — plus gas sold for vehicles, call termination and
 * an importer's onward supply of raw tobacco. A shop reselling excise goods pays none. Excise goods
 * acquired for maturing are passed on as `Maturing`, for their excise to be credited (189.5).
 */
#[Article('182–184', 'Excise taxpayer and taxable operations')]
final class IdentifyOperation implements Stage
{
    public function handle(Duty $d, Closure $next): Outcome
    {
        $event = $d->event;

        if ($event instanceof TemporaryAdmission) {
            return $d->notTaxable(new Citation('183.ბ'), 'Excise is charged on import, release into free circulation (8.47); temporary admission is another customs procedure (8.48).');
        }

        $commodity = $event instanceof Import || $event instanceof Pay || $event instanceof AcquireForMaturing ? $event->commodity : null;

        if ($commodity === null) {
            return $d->notTaxable(new Citation('183'), 'No excise goods are involved.');
        }

        if ($commodity->isSideCar()) {
            return $d->notTaxable(new Citation('188.1'), 'Row 4¹ taxes heading 8711 but its side-cars (ეტლი); a side-car on its own is not excise goods.');
        }

        if (!$this->isExcisable($d, $commodity)) {
            return $d->notTaxable(new Citation('188'), "HS {$commodity->hsCode} is not excise goods.");
        }

        if ($event instanceof AcquireForMaturing) {
            return $next($d->as($commodity, $event->acquirer, Operation::Maturing));
        }

        if ($event instanceof Import) {
            return $next($d->as($commodity, $event->importer, Operation::Import));
        }

        $supplier = $event->payee;

        return match (true) {
            $commodity->hsCode === Calls::MOBILE || $commodity->hsCode === Calls::FIXED
                => $next($d->as($commodity, $supplier, Operation::CallTermination)),
            $commodity->startsWith('271121') => $next($d->as($commodity, $supplier, Operation::GasForVehicles)),
            $supplier->is(Status::ExciseProducer) && $event->place()->isExport()
                => $next($d->as($commodity, $supplier, Operation::Export)),
            $supplier->is(Status::ExciseProducer) => $next($d->as($commodity, $supplier, Operation::ProducerSupply)),
            $this->isRawTobacco($commodity) => $next($d->as($commodity, $supplier, Operation::RawTobaccoSupply)),
            default => $d->notTaxable($this, 'Excise is charged on production, import and export; a reseller pays none.'),
        };
    }

    /**
     * Excise goods (188.1, 188¹.1, 188.3): a row of the table in force on the day, or goods the table
     * lists whatever the day — those with their own rate rules, and tobacco, whose rows are recorded
     * only from 15 July 2020 (2401, 2403, and the e-cigarette liquids: 3824 90 980 01 until Law
     * №4022 renumbered them from 26 January 2024, 2404 12 and 2404 19 900 after), so a day without
     * a row is Unresolved, not untaxed.
     */
    private function isExcisable(Duty $d, Commodity $c): bool
    {
        return $d->table->find($c) !== null
            || $c->isPassengerCar() || $c->isMotorcycle()
            || $c->startsWith('2401') || $c->startsWith('2402') || $c->startsWith('2403')
            || $c->startsWith('240411') || $c->startsWith('240412') || $c->startsWith('240419900')
            || $c->startsWith('38249098001')
            || $c->startsWith('2203') || $c->startsWith('2204') || $c->startsWith('2205')
            || $c->startsWith('2206') || $c->startsWith('2207') || $c->startsWith('2208')
            || in_array($c->hsCode, [Calls::MOBILE, Calls::FIXED], true);
    }

    /** 182.1.ზ — an importer supplying the raw tobacco it imported. */
    private function isRawTobacco(Commodity $c): bool
    {
        return $c->startsWith('2401') || $c->startsWith('240311') || $c->startsWith('240319') || $c->startsWith('240391');
    }
}
