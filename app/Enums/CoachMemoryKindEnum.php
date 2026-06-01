<?php

declare(strict_types=1);

namespace App\Enums;

enum CoachMemoryKindEnum: string
{
    case Preference = 'preference';
    case Goal = 'goal';
    case Condition = 'condition';
    case Fact = 'fact';
    case Instruction = 'instruction';
    case Dislike = 'dislike';

    /**
     * Safety-relevant kinds (medical conditions, standing instructions) are always recalled and are
     * never auto-pruned by age — losing an allergy or a standing instruction is a real-world hazard.
     */
    public function isProtected(): bool
    {
        return $this === self::Condition || $this === self::Instruction;
    }
}
