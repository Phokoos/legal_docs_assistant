<?php

namespace App\Enums;

enum ClauseType: string
{
    case Term = 'term';
    case Termination = 'termination';
    case Renewal = 'renewal';
    case GoverningLaw = 'governing_law';
    case Liability = 'liability';
    case Confidentiality = 'confidentiality';
    case Payment = 'payment';
    case Assignment = 'assignment';

    /**
     * Regular expression that marks a paragraph as belonging to this clause.
     */
    public function pattern(): string
    {
        return match ($this) {
            self::Term => '/\bterm of (this|the) agreement\b|\bterm\.|\bexpir/i',
            self::Termination => '/\bterminat/i',
            self::Renewal => '/\brenew/i',
            self::GoverningLaw => '/\bgoverning law\b|\bgoverned by\b|\blaws of\b/i',
            self::Liability => '/\bliabilit|\bliable\b/i',
            self::Confidentiality => '/\bconfidential/i',
            self::Payment => '/\bpayment|\bfees?\b|\binvoice/i',
            self::Assignment => '/\bassign(ment|ed|able)?\b/i',
        };
    }
}
