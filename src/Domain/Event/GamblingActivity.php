<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Event;

/**
 * The gambling activities profit tax looks at month by month rather than on distribution
 * (97.9–9³, 98.5–6, 309.16).
 */
enum GamblingActivity
{
    /** სისტემურ-ელექტრონული ფორმით ტოტალიზატორის თამაშობები — 97.9 (309.16), 97.9³ */
    case OnlineTotalizator;
    /** სათამაშო აპარატების სალონი — 97.9¹ */
    case GamingHall;
    /** სისტემურ-ელექტრონული ფორმით აზარტული თამაშობები — 97.9¹ */
    case OnlineGambling;

    /** 98.5 and 97.9³ give a part of their own to foreign citizens playing online; a gaming hall has none. */
    public function isOnline(): bool
    {
        return $this !== self::GamingHall;
    }

    /** The parts of Art. 97 that give this activity its own object, which 97.1 sets aside. */
    public function objectArticles(): string
    {
        return $this === self::OnlineTotalizator ? '97.9, 97.9³' : '97.9¹';
    }

    public function describe(): string
    {
        return match ($this) {
            self::OnlineTotalizator => 'an online totalizator',
            self::GamingHall => 'a gaming hall',
            self::OnlineGambling => 'online gambling',
        };
    }
}
