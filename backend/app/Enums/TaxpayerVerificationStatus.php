<?php

namespace App\Enums;

enum TaxpayerVerificationStatus: string
{
    case Pending = 'Pending';
    case NeedsInfo = 'Needs_Info';
    case Approved = 'Approved';
    case Rejected = 'Rejected';
    case Suspended = 'Suspended';
}
