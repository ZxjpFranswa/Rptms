<?php

namespace App\Enums;

enum ExemptionClaimStatus: string
{
    case None = 'None';
    case Submitted = 'Submitted';
    case PendingReview = 'Pending_Review';
    case VerifiedClaim = 'Verified_Claim';
    case NotEstablished = 'Not_Established';
}
