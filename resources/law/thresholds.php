<?php

/*
 * Amounts the Tax Code draws lines at — consolidated publication of 30/09/2026.
 * tax => key => [article, [effective-from => GEL]]. '' means "since before the recorded history".
 * Add a dated entry when the law changes, or move to the database (GEORGIAN_TAX_LAW_SOURCE=database).
 */

return [
    'income' => [
        'gifts'                    => ['82.1.თ', ['' => 1_000]],      // gifts received in a year
        'distant_heirs'            => ['82.1.ი', ['' => 150_000]],    // from III- and IV-order heirs in a year
        'agricultural_produce'     => ['82.1.ლ', ['' => 200_000]],    // own produce supplied in a year
        'agricultural_salary'      => ['82.1.ც', ['' => 200_000]],    // employer's produce supplied in a year
        'lottery_win'              => ['82.1.ღ', ['' => 1_000]],      // one win
        'tournament_prize_fund'    => ['82.1.ძ²', ['2026-10-30' => 3_000_000]], // an international gambling tournament's prize fund must exceed (added by Law №1904/5-VIმს-XIმპ)
        'private_pension'          => ['82.1.ბ⁴.ა', ['' => 6_000]],   // contributions in a year
        'allowance'                => ['82.2.ა', ['' => 3_000]],      // veterans, mothers of Georgia, single, adoptive and foster parents, a year
        'allowance_disability'     => ['82.2.ბ', ['' => 6_000]],      // disabled since childhood, severe or significant disability, a year
        'allowance_peacekeeper'    => ['82.2.ბ¹', ['' => 6_000]],     // seriously injured in a peace operation, a year
        'allowance_high_mountain'  => ['82.2.გ', ['' => 6_000]],      // high-mountain residents, from work there, a year
        'allowance_high_mountain_parent' => ['82.2.ა.ვ', ['' => 3_000]], // a high-mountain parent of one or two, budget salary there whose tax is halved, a year
        'small_business'           => ['90.2', ['' => 500_000]],      // turnover in a year
        'small_business_wine'      => ['88.3', ['' => 700_000]],      // wine-making and agro-tourism
        'small_business_salaries'  => ['94.4', ['' => 6_000]],        // salaries untaxed at source in a year
        'small_employer_last_year' => ['94.4', ['' => 50_000]],       // the employer's income the year before
    ],
    'vat' => [
        'registration'             => ['165.1', ['' => 100_000]],     // taxable turnover over 12 months
        'gift_to_person'           => ['157.ი', ['' => 50]],          // gifts to one person in a year
        'tax_free_receipt'         => ['181.6.ბ', ['' => 200]],       // a foreign citizen's receipt, without VAT, must exceed
    ],
    'import' => [
        'traveller_food'           => ['199.დ.ა', ['' => 500]],       // food, once a day
        'personal_goods'           => ['199.დ.ბ', ['' => 500]],       // chapters 28–97, once in 30 days
        'returning_resident'       => ['199.დ.დ', ['' => 15_000]],    // after more than 6 months abroad
        'postal_goods'             => ['199.დ.ვ', ['' => 300]],       // chapters 28–97 by post
        'air_traveller_goods'      => ['199.დ.ზ', ['' => 3_000]],     // chapters 28–97 by air
    ],
    'property' => [
        'family_income'            => ['206.1.ა', ['' => 100_000]],   // last year's family income
    ],
];
