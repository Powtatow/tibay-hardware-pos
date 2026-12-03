<?php

namespace App\Enums;

enum ReturnStatus: string
{
    case Waiting = 'waiting';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
