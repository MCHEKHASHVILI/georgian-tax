<?php

/*
 * Excise rates per unit — Tax Code of Georgia, Art. 188.1 (consolidated 30/09/2026).
 * Each row: HS prefix => [unit, GEL per unit, description]. The longest matching prefix wins.
 * Cars, motorcycles, cigarettes and heated tobacco, alcohol and international call termination
 * have their own rules in src/Excise/Rate — they are not in this table.
 *
 * Quantities are given in the row's unit: t = tonne, kg, ml, 1000 m³, stick, 20 pieces.
 *
 * A row whose history is known adds 'from': effective-from date => GEL per unit, the latest on or
 * before the day applying (its own rate is today's); before its first date the row is not in force.
 * The tobacco rows have it:
 *   - on 1 January 2024 the table gave raw tobacco (2401) and every 2403 row 60 GEL/kg and cigars
 *     1.9 per stick (consolidated publication matsne 1043717 publication 218); the nicotine liquids'
 *     rows (2404 12 000 00, 2404 19 900 00, 1.0 per ml) are in its version from 26 January 2024,
 *     when Law №4022 of 15.12.2023 renumbered the table's HS codes. Those dates are where the
 *     reading starts, not when the figures began: an earlier day has no row;
 *   - from 13 June 2024, Law №4203-XIVმს-Xმპ of 29.05.2024 (matsne 6177582, in force on
 *     publication, Art. 2) restated the tobacco column: raw and 2403 tobacco 30 GEL/kg, cigars 1.9,
 *     liquids 1.0 unchanged;
 *   - from 1 January 2025, Law №134-Iმს-XIმპ of 13.12.2024 (matsne 6328917, Art. 2) replaced it:
 *     cigars 2.1, liquids 1.2, tobacco by weight 30 unchanged;
 *   - from 1 January 2026, Law №1114-IVმს-XIმპ of 26.11.2025 (matsne 6681174, Art. 2) replaced it
 *     again, these rows unchanged.
 * Cigarettes, cigarillos and heated tobacco are in excise_rules.php, with the same history.
 */

return [
    // Tobacco
    '2401'           => ['kg', 30, 'Raw tobacco and tobacco waste', 'from' => [
        '2024-01-01' => 60,    // publication 218
        '2024-06-13' => 30,    // Law №4203-XIVმს-Xმპ; unchanged by №134 and №1114
    ]],
    '2402 10 000 01' => ['stick', 2.1, 'Cigars', 'from' => [
        '2024-01-01' => 1.9,   // publication 218; restated by Law №4203
        '2025-01-01' => 2.1,   // Law №134-Iმს-XIმპ; unchanged by №1114
    ]],
    '2403'           => ['kg', 30, 'Smoking, homogenized, chewing and snuff tobacco', 'from' => [
        '2024-01-01' => 60,    // publication 218
        '2024-06-13' => 30,    // Law №4203-XIVმს-Xმპ; unchanged by №134 and №1114
    ]],
    '2404 12'        => ['ml', 1.2, 'Nicotine liquids for e-cigarettes', 'from' => [
        '2024-01-26' => 1.0,   // publication 218, as renumbered by Law №4022; restated by Law №4203
        '2025-01-01' => 1.2,   // Law №134-Iმს-XIმპ; unchanged by №1114
    ]],
    '2404 19 900'    => ['ml', 1.2, 'Other non-combustion nicotine liquids', 'from' => [
        '2024-01-26' => 1.0,   // publication 218, as renumbered by Law №4022; restated by Law №4203
        '2025-01-01' => 1.2,   // Law №134-Iმს-XIმპ; unchanged by №1114
    ]],

    // Gases
    '2709 00 100'    => ['t', 300, 'Natural gas condensate'],
    '2711'           => ['t', 300, 'Liquefied gases — LNG, propane, butanes, ethylene and others'],
    '2711 21'        => ['1000 m³', 200, 'Natural gas in gaseous state (for vehicles — 182.1.დ)'],
    '2901'           => ['t', 300, 'Saturated and unsaturated acyclic hydrocarbons'],

    // Petroleum products
    '2710 12'        => ['t', 500, 'Light distillates — petrol'],
    '2710 19 1'      => ['t', 440, 'Medium distillates — kerosene, jet fuel'],
    '2710 19 2'      => ['t', 440, 'Medium distillates — kerosene, jet fuel'],
    '2710 19 3'      => ['t', 400, 'Gas oils — diesel'],
    '2710 19 4'      => ['t', 400, 'Gas oils — diesel'],
    '2710 19 7'      => ['t', 800, 'Heavy oils and lubricating oils'],
    '2710 19 8'      => ['t', 800, 'Lubricating oils'],
    '2710 19 9'      => ['t', 800, 'Other lubricating and heavy oils'],
    '2710 20 1'      => ['t', 400, 'Gas oils with biodiesel'],
    '2710 20 9'      => ['t', 800, 'Other oils with biodiesel'],
    '2710 91'        => ['t', 800, 'Waste oils containing PCBs, PCTs or PBBs'],
    '2710 99'        => ['t', 100, 'Waste oils — bilge water and tank washings'],
    '3826'           => ['t', 150, 'Biodiesel and its blends'],
    '3911 90'        => ['t', 400, 'Liquid pyrolysis product'],

    // Coal-tar oils, additives, solvents, lubricants
    '2707 10'        => ['t', 400, 'Benzol'],
    '2707 20'        => ['t', 400, 'Toluol'],
    '2707 30'        => ['t', 400, 'Xylol'],
    '2707 50'        => ['t', 400, 'Aromatic hydrocarbon mixtures'],
    '2707 99'        => ['t', 350, 'Other high-temperature coal-tar oils'],
    '2707 99 800'    => ['t', 400, 'Phenols'],
    '2712 20'        => ['t', 400, 'Paraffin wax'],
    '2902'           => ['t', 400, 'Cyclic hydrocarbons'],
    '3811'           => ['t', 400, 'Anti-knock and other fuel additives'],
    '3814'           => ['t', 400, 'Organic solvents and thinners'],
    '2905'           => ['t', 400, 'Acyclic alcohols — methanol, propanol, butanol, octanol'],
    '2909 19'        => ['t', 400, 'Acyclic ethers, including ETBE'],
    '2912 11'        => ['t', 400, 'Methanal (formaldehyde)'],
    '3403'           => ['t', 800, 'Lubricating preparations'],
];
