<?php

/*
 * Tax rates, keyed by the article that sets them.
 * Each entry maps an effective-from date to a percent; add a row when the law changes.
 * Source: Tax Code of Georgia, consolidated publication of 30/09/2026.
 *
 * The percents are verified against that publication. The effective-from dates are not historic —
 * they only mark these rates as valid from the Code's start. Don't assess pre-2026 events
 * without checking the rate history for the year in question.
 *
 * Exceptions, whose first date is the day the law that set them took effect (the seeder records
 * that law as the value's act, GeorgiaLegislationSeeder::INTRODUCED): 81.3¹ and 98.6, from
 * 1 January 2025 by Law №134-Iმს-XIმპ of 13.12.2024 (Art. 2), which replaced 81.3¹ and added 98.6.
 * Before then there is no value here: an event is Unresolved.
 */

return [
    // General — Art. 81
    '81.1'      => ['2011-01-01' => 20],   // general rate
    '81.2'      => ['2011-01-01' => 5],    // residential rent, no deductions
    '81.3'      => ['2011-01-01' => 5],    // gain on a dwelling with land, or a car
    '81.3¹'     => ['2025-01-01' => 20],   // gaming-hall / online gambling organizer (as replaced by Law №134-Iმს-XIმპ of 13.12.2024; the earlier text is not at hand)
    '81.3²'     => ['2011-01-01' => 5],    // withdrawals from gaming machines or accounts (Art. 80.8)
    '81.3³'     => ['2011-01-01' => 5],    // organizer's income from foreign players
    '82.2.ა.ვ'  => ['2011-01-01' => 50],   // a high-mountain parent of one or two: the tax on budget salary there, up to 3,000 a year, is cut by this share

    // Status regimes
    '23.7'      => ['2017-01-01' => 5],    // international company employees
    '90.1'      => ['2011-01-01' => 1],    // small business
    '90.2'      => ['2011-01-01' => 3],    // small business above the turnover threshold
    '95³.1.ბ'   => ['2011-01-01' => 3],    // fixed tax as a share of income

    // Withholding by income type — Art. 130–133³
    '130.1'     => ['2011-01-01' => 5],    // dividends
    '131.1'     => ['2011-01-01' => 5],    // interest
    '132.1'     => ['2011-01-01' => 20],   // royalty to resident individuals
    '133².1'    => ['2012-01-01' => 5],    // tourist enterprise payouts
    '133³.1'    => ['2011-01-01' => 3],    // listed goods from individuals, no waybill

    // Non-residents without a Georgian PE — Art. 134
    '134.1.ბ¹'  => ['2011-01-01' => 5],    // royalty
    '134.1.გ'   => ['2011-01-01' => 10],   // international transport and telecom
    '134.1.დ'   => ['2011-01-01' => 4],    // oil and gas subcontractors
    '134.1.ე'   => ['2011-01-01' => 10],   // other Georgian-source income
    '134.1¹'    => ['2011-01-01' => 15],   // payee in a preferential-tax country

    // Profit tax — Art. 98, 23, 155
    '98.1'      => ['2017-01-01' => 15],   // distributed profit and other outflows
    '98.4'      => ['2023-01-01' => 20],   // banks and lenders, on annual profit
    '98.5'      => ['2017-01-01' => 5],    // online gambling and totalizators: the part from foreign players
    '98.6'      => ['2025-01-01' => 20],   // gaming halls and online gambling, on stakes less winnings (added by Law №134-Iმს-XIმპ of 13.12.2024)
    '309.16'    => ['2017-01-01' => 7],    // online totalizator: the month's stakes
    '23.10'     => ['2017-01-01' => 5],    // international company
    '98³.3.ა'   => ['2017-01-01' => 10],   // charity donations: free up to this share of last year's net profit
    '98⁴.2'     => ['2017-01-01' => 1],    // representation costs: free up to this share of last year's revenue
    '98⁴.3'     => ['2017-01-01' => 1],    // … in the founding year, of the year's own costs
    '155.1'     => ['2011-01-01' => 25],   // each of the four current payments: this share of last year's annual tax
    '155.3'     => ['2011-01-01' => 50],   // current payments may be reduced when the year's expected taxable profit falls by at least this share

    // VAT — Art. 166, 177
    '166'       => ['2011-01-01' => 18],
    '177.5.ა'   => ['2011-01-01' => 20],   // fixed asset in mixed use: VAT credited in full at once if last year's operations without credit were under this share of the turnover
    '177.7'     => ['2011-01-01' => 5],    // mixed use: full credit if operations without credit are under this share of the year's turnover

    // Excise — Art. 189
    '189.8'     => ['2011-01-01' => 100],  // refund on a car or motorcycle exported within 180 days of release

    // Import tax — Art. 197–198
    '197.4'     => ['2011-01-01' => 3],    // temporary admission: per calendar month, of the import tax on release
    '198.3'     => ['2011-01-01' => 100],  // refund on a car exported within 180 days of release

    // Property tax — Art. 205
    '205.4'     => ['2011-01-01' => 50],   // current payment may be reduced when the year's expected tax falls by at least this share
];
