<?php

/*
 * The excise rates that the rules in src/Excise/Rate apply, rather than the HS table in excise.php:
 * cars (188.9–17), motorcycles by age (188.1, row 4¹), cigarettes, cigarillos and heated tobacco
 * (188.1 with 188.1¹), alcoholic drinks (188¹.1) and international call termination (188.3).
 * Tax Code of Georgia, consolidated publication of 30/09/2026.
 *
 * table => key => ['article', 'unit', 'rate', 'description'] — 'rate' in GEL per unit, or for a
 * '×' or '%' unit the multiplier or reduction the article sets. Tobacco rows add 'percent', the
 * share of the retail price (188.1¹). The rules decide which row applies; the figures live here
 * (and in the database, GEORGIAN_TAX_LAW_SOURCE=database) so an amendment changes no code.
 *
 * A row whose history is known gives it under 'from': effective-from date => the figures that
 * changed ('rate', 'percent'), the latest on or before the day applying; before its first date the
 * row is not in force; null figures end the row from that date. The tobacco rows have it:
 *   - from 15 July 2020 the 188.1 table gave cigarettes 1.7, heated tobacco (capsules and the like
 *     2403 99 900 01, non-combustion sticks 2403 99 900 02) 1.7 and cigarillos 2.2 per 20, and
 *     188.1¹.ა–ბ added 30% of the retail price to cigarettes and heated tobacco — cigarillos had no
 *     share (consolidated publication matsne 1043717 publication 167, in force 15/07/2020–16/09/2020,
 *     whose amendment list for 188 ends with Law №6343 of 12.06.2020; publications 173 of 2021 and
 *     194 of 16/12/2022–09/02/2023 give the same; 188's list has no law between №6343 and №2768).
 *     15 July 2020 is where the reading starts, not when the figures began: an earlier day has no row;
 *   - from 18 April 2023, Law №2768-XIმს-Xმპ of 05.04.2023 (matsne 5771372, Art. 1.16.ბ, in force on
 *     publication, Art. 2) added 188.1¹.გ: cigarillos 2.2 per 20 + 30% of the retail price
 *     (publication 206 of 04/10/2023–01/11/2023, after Law №2882 of 16.05.2023, gives the same);
 *   - from 26 January 2024, Law №4022-XIIIმს-Xმპ of 15.12.2023 (matsne 6003250, Art. 1.16, in force
 *     on the 30th day after its publication of 28.12.2023, Art. 2.3; publication 218's version
 *     begins that day) moved heated tobacco to 2404 11 000 00, 1.7 per 20 unchanged: the
 *     `heated_2403` row ends there. The `heated` row (2404 11) is read from 1 January 2024
 *     (publication 218), the code's own start aside. Law №4203-XIVმს-Xმპ of 29.05.2024 (matsne
 *     6177582, in force on publication, 13.06.2024) restated the tobacco column with these figures
 *     unchanged. Those are the only 2024 laws in 188's amendment list before №134 (publication 228);
 *   - from 1 January 2025, Law №134-Iმს-XIმპ of 13.12.2024 (Art. 2) replaced the tobacco column of
 *     the 188.1 table: cigarettes 1.9, heated tobacco 1.85, cigarillos 2.4 per 20; 188.1¹ then added
 *     30% of the retail price to each (consolidated publication of 13/05/2025, matsne 1043717
 *     publication 228);
 *   - from 1 January 2026, Law №1114-IVმს-XIმპ of 26.11.2025 (Art. 2) replaced the column again
 *     (cigarettes 2.75, local quota cigarettes 1.3, heated tobacco 2.70, cigarillos 2.4) and
 *     188.1¹.ა–ბ (20%), adding 188.1¹.ა¹ (15%); 188.1¹.გ (30%) unchanged.
 * The rates before 15 July 2020 are not at hand.
 */

return [
    'excise.188.cars' => [
        '188.9'  => ['article' => '188.9', 'unit' => 'car', 'rate' => 100, 'description' => 'Sports car'],
        '188.10' => ['article' => '188.10', 'unit' => 'cm³', 'rate' => 1.0, 'description' => 'Classic car'],
        '188.12' => ['article' => '188.12', 'unit' => 'cm³', 'rate' => 1.5, 'description' => 'Passenger car, 0 to 6 years'],
        '188.13' => ['article' => '188.13', 'unit' => 'cm³', 'rate' => 4.5, 'description' => 'Passenger car, over 6 years'],
        '188.14' => ['article' => '188.14', 'unit' => '%', 'rate' => 60, 'description' => 'Left-hand-drive hybrid, 0 to 6 years: 188.12 rate reduced by'],
        '188.15' => ['article' => '188.15', 'unit' => '×', 'rate' => 3, 'description' => 'Right-hand drive, 0 to 6 years: times the 188.12 rate'],
        '188.16' => ['article' => '188.16', 'unit' => '×', 'rate' => 3, 'description' => 'Right-hand drive, over 6 years: times the 188.13 rate'],
        '188.17' => ['article' => '188.17', 'unit' => 'car', 'rate' => 3000, 'description' => 'Right-hand-drive electric car'],
    ],

    // Age in years (the event year minus the year made); '>14' is row ჟ, "over 14 years".
    'excise.188.1.motorcycles' => [
        '0'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 1.5, 'description' => 'Motorcycle, under 1 year (ა)'],
        '1'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 1.3, 'description' => 'Motorcycle, 1 year (ბ)'],
        '2'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 0.7, 'description' => 'Motorcycle, 2 years (გ)'],
        '3'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 0.7, 'description' => 'Motorcycle, 3 years (დ)'],
        '4'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 0.7, 'description' => 'Motorcycle, 4 years (ე)'],
        '5'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 0.7, 'description' => 'Motorcycle, 5 years (ვ)'],
        '6'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 0.8, 'description' => 'Motorcycle, 6 years (ზ)'],
        '7'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 0.8, 'description' => 'Motorcycle, 7 years (თ)'],
        '8'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 0.8, 'description' => 'Motorcycle, 8 years (ი)'],
        '9'   => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 0.8, 'description' => 'Motorcycle, 9 years (კ)'],
        '10'  => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 1.0, 'description' => 'Motorcycle, 10 years (ლ)'],
        '11'  => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 1.3, 'description' => 'Motorcycle, 11 years (მ)'],
        '12'  => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 1.5, 'description' => 'Motorcycle, 12 years (ნ)'],
        '13'  => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 1.8, 'description' => 'Motorcycle, 13 years (ო)'],
        '14'  => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 2.1, 'description' => 'Motorcycle, 14 years (პ)'],
        '>14' => ['article' => '188.1', 'unit' => 'cm³', 'rate' => 2.4, 'description' => 'Motorcycle, over 14 years (ჟ)'],
    ],

    // 'rate' per 20 from the 188.1 table, plus 'percent' of the retail price per 20 (188.1¹).
    'excise.188.1.tobacco' => [
        'cigarettes'  => ['article' => '188.1¹.ა', 'unit' => '20 sticks', 'description' => 'Cigarettes (2402 20)', 'from' => [
            '2020-07-15' => ['rate' => 1.7, 'percent' => 30],    // publications 167, 173, 194, 206, 218; restated by Law №4203
            '2025-01-01' => ['rate' => 1.9, 'percent' => 30],    // Law №134-Iმს-XIმპ
            '2026-01-01' => ['rate' => 2.75, 'percent' => 20],   // Law №1114-IVმს-XIმპ
        ]],
        'local_quota' => ['article' => '188.1¹.ა¹', 'unit' => '20 sticks', 'description' => 'Local cigarettes, up to 35 million packs a year (2402 20)', 'from' => [
            '2026-01-01' => ['rate' => 1.3, 'percent' => 15],    // added by Law №1114-IVმს-XIმპ
        ]],
        'heated'      => ['article' => '188.1¹.ბ', 'unit' => '20 sticks', 'description' => 'Heated tobacco, capsules and the like (2404 11 000 00)', 'from' => [
            '2024-01-01' => ['rate' => 1.7, 'percent' => 30],    // publication 218; restated by Law №4203
            '2025-01-01' => ['rate' => 1.85, 'percent' => 30],   // Law №134-Iმს-XIმპ
            '2026-01-01' => ['rate' => 2.70, 'percent' => 20],   // Law №1114-IVმს-XIმპ
        ]],
        'heated_2403' => ['article' => '188.1¹.ბ', 'unit' => '20 sticks', 'description' => 'Heated tobacco, capsules and the like (2403 99 900 01, 2403 99 900 02; until Law №4022)', 'from' => [
            '2020-07-15' => ['rate' => 1.7, 'percent' => 30],    // publications 167, 173, 194, 206
            '2024-01-26' => null,                                // Law №4022-XIIIმს-Xმპ: now 2404 11 000 00 ('heated')
        ]],
        // Before 188.1¹.გ (Law №2768), the 188.1 table's rate alone: no share of the retail price.
        'cigarillos'  => ['article' => '188.1¹.გ', 'unit' => '20 sticks', 'description' => 'Cigarillos (2402 10 000 02)', 'from' => [
            '2020-07-15' => ['rate' => 2.2, 'percent' => 0],     // publications 167, 173, 194: 188.1 only
            '2023-04-18' => ['rate' => 2.2, 'percent' => 30],    // Law №2768-XIმს-Xმპ added 188.1¹.გ; publications 206, 218; restated by Law №4203
            '2025-01-01' => ['rate' => 2.4, 'percent' => 30],    // Law №134-Iმს-XIმპ; unchanged by №1114
        ]],
    ],

    // By row of the 188¹.1 table.
    'excise.188¹.1' => [
        '1' => ['article' => '188¹.1', 'unit' => 'litre × % vol', 'rate' => 0.12, 'description' => 'Beer'],
        '2' => ['article' => '188¹.1', 'unit' => 'litre', 'rate' => 5, 'description' => 'Other fermented drink over 5%'],
        '3' => ['article' => '188¹.1', 'unit' => 'litre', 'rate' => 0.6, 'description' => 'Other fermented drink 5% or less'],
        '4' => ['article' => '188¹.1', 'unit' => 'litre', 'rate' => 5, 'description' => 'Intermediate drink'],
        '5' => ['article' => '188¹.1', 'unit' => 'litre pure alcohol', 'rate' => 22.5, 'description' => 'High-strength drink'],
        '6' => ['article' => '188¹.1', 'unit' => 'litre pure alcohol', 'rate' => 7.5, 'description' => 'Ethyl alcohol (2207)'],
        '7' => ['article' => '188¹.1', 'unit' => 'litre pure alcohol', 'rate' => 15, 'description' => 'Brandy, rum, liqueur and the like (2208 20, 2208 60, 2208 90 330/380/480/710)'],
    ],

    'excise.188.3' => [
        'mobile' => ['article' => '188.3.ბ', 'unit' => 'minute', 'rate' => 0.15, 'description' => 'International call ending on a mobile network'],
        'fixed'  => ['article' => '188.3.გ', 'unit' => 'minute', 'rate' => 0.08, 'description' => 'International call ending on a fixed network'],
    ],
];
