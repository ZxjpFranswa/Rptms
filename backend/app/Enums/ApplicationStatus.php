<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Draft = 'Draft';
    case PendingAssessorReview = 'Pending_Assessor_Review';
    case PendingIntake = 'Pending_Intake';
    case UnderReview = 'Under_Review';
    case OnHold = 'On_Hold';
    case Returned = 'Returned';
    case Rejected = 'Rejected';
    case Active = 'Active';
}
