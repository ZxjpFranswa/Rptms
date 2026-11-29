<?php

namespace App\Enums;

enum PropertyRecordStatus: string
{
    case Active = 'Active';
    case OnHold = 'On_Hold';
    case Superseded = 'Superseded';
    case Retired = 'Retired';
}
